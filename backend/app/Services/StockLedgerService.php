<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\BatchStatusHistory;
use App\Models\CollectionEvent;
use App\Models\StockLedgerEntry;
use App\Models\StockPeriodClose;
use App\Models\StockPeriodCloseLine;
use App\Models\StorageLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockLedgerService
{
    public function __construct(private readonly AuditService $auditService) {}

    public function backfillMissingBatchIns(): void
    {
        $batches = Batch::with('latestEffectiveResult')
            ->whereDoesntHave('stockLedgerEntries', fn ($q) => $q->where('type', 'in'))
            ->get();

        foreach ($batches as $batch) {
            $eff = $batch->latestEffectiveResult;
            $locId = (int) ($eff?->storage_location_id ?? $batch->storage_location_id);
            $liters = (float) ($eff?->total_liters ?? $batch->total_liters);
            $kg = (float) ($eff?->total_kg ?? $batch->total_kg);
            if ($liters <= 0) {
                continue;
            }

            $this->recordBatchIn(
                batch: $batch,
                storageLocationId: $locId,
                liters: $liters,
                kg: $kg,
                actorUserId: (int) $batch->created_by,
                entryDate: $batch->created_at?->toDateString() ?? now()->toDateString(),
                reason: "Backfilled stock In for {$batch->batch_code}."
            );
        }
    }

    public function recordBatchIn(
        Batch $batch,
        int $storageLocationId,
        float $liters,
        float $kg,
        int $actorUserId,
        ?string $entryDate = null,
        ?string $reason = null
    ): StockLedgerEntry {
        $now = now();

        return StockLedgerEntry::create([
            'batch_id' => $batch->id,
            'storage_location_id' => $storageLocationId,
            'type' => 'in',
            'liters' => round($liters, 4),
            'kg' => round($kg, 4),
            'entry_date' => $entryDate ?? $now->toDateString(),
            'recorded_at' => $now,
            'category' => null,
            'reason' => $reason ?? "Initial stock In for {$batch->batch_code}.",
            'reverses_entry_id' => null,
            'period_close_id' => null,
            'source' => 'batch',
            'created_by' => $actorUserId,
            'created_at' => $now,
        ]);
    }

    /**
     * Records a manual Loss entry on a batch (FR-F02, FR-F03, FR-F07, FR-F09).
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordLoss(
        Batch $batch,
        array $payload,
        int $actorUserId,
        ?string $ipAddress = null
    ): StockLedgerEntry {
        return DB::transaction(function () use ($batch, $payload, $actorUserId, $ipAddress) {
            $entryDate = (string) ($payload['entry_date'] ?? now()->toDateString());
            $this->assertPeriodOpen($entryDate);

            $category = (string) ($payload['category'] ?? '');
            if (! array_key_exists($category, StockLedgerEntry::LOSS_CATEGORIES)) {
                throw ValidationException::withMessages(['category' => 'Select a valid loss category.']);
            }

            $reason = trim((string) ($payload['reason'] ?? ''));
            if (mb_strlen($reason) < 5) {
                throw ValidationException::withMessages(['reason' => 'Loss reason is required (min 5 characters).']);
            }

            $qty = (float) ($payload['quantity'] ?? 0);
            if ($qty <= 0) {
                throw ValidationException::withMessages(['quantity' => 'Quantity must be greater than zero.']);
            }

            $unit = (string) ($payload['unit'] ?? 'liters');
            $balance = $this->batchBalance($batch->id);
            $eff = $batch->latestEffectiveResult;
            $effLiters = (float) ($eff?->total_liters ?? $batch->total_liters);
            $effKg = (float) ($eff?->total_kg ?? $batch->total_kg);
            $density = $effLiters > 0 ? ($effKg / $effLiters) : CollectionEvent::UCO_DENSITY_KG_PER_LITER;

            if ($unit === 'kg') {
                $lossKg = round($qty, 4);
                $lossLiters = round($lossKg / ($density > 0 ? $density : 0.92), 4);
            } else {
                $lossLiters = round($qty, 4);
                $lossKg = round($lossLiters * $density, 4);
            }

            if ($lossLiters - $balance['liters'] > 0.0001) {
                throw ValidationException::withMessages([
                    'quantity' => 'Loss exceeds current batch balance (' . number_format($balance['liters'], 2) . ' L available).',
                ]);
            }

            // FR-F02: Clear residual rounding dust (< 0.05) when taking 100% of remaining balance.
            if (abs($balance['liters'] - $lossLiters) <= 0.0001) {
                $lossLiters = $balance['liters'];
                $lossKg = $balance['kg'];
            } elseif (abs($balance['kg'] - $lossKg) <= 0.05) {
                $lossKg = $balance['kg'];
            }

            $locationId = (int) ($eff?->storage_location_id ?? $batch->storage_location_id);
            $now = now();

            $entry = StockLedgerEntry::create([
                'batch_id' => $batch->id,
                'storage_location_id' => $locationId,
                'type' => 'loss',
                'liters' => -1 * $lossLiters,
                'kg' => -1 * $lossKg,
                'entry_date' => $entryDate,
                'recorded_at' => $now,
                'category' => $category,
                'reason' => $reason,
                'reverses_entry_id' => null,
                'period_close_id' => null,
                'source' => 'manual_loss',
                'created_by' => $actorUserId,
                'created_at' => $now,
            ]);

            $this->syncDepletedStatus($batch->fresh(), $actorUserId, $now);

            $this->auditService->log(
                actorUserId: $actorUserId,
                action: 'stock_loss_recorded',
                entityType: 'stock_ledger_entry',
                entityId: $entry->id,
                metadata: [
                    'batch_id' => $batch->id,
                    'batch_code' => $batch->batch_code,
                    'category' => $category,
                    'liters' => $lossLiters,
                    'kg' => $lossKg,
                    'reason' => $reason,
                ],
                ipAddress: $ipAddress
            );

            return $entry;
        });
    }

    public function reverseEntry(
        StockLedgerEntry $entry,
        string $reason,
        int $actorUserId,
        ?string $ipAddress = null
    ): StockLedgerEntry {
        return DB::transaction(function () use ($entry, $reason, $actorUserId, $ipAddress) {
            if (mb_strlen(trim($reason)) < 5) {
                throw ValidationException::withMessages(['reason' => 'Reversal reason is required (min 5 characters).']);
            }
            if ($entry->reversedBy()->exists()) {
                throw ValidationException::withMessages(['entry' => 'This ledger entry has already been reversed.']);
            }
            if ($entry->type === 'reversal') {
                throw ValidationException::withMessages(['entry' => 'A reversal entry cannot be reversed.']);
            }

            $entryDate = now()->toDateString();
            $this->assertPeriodOpen($entryDate);
            $now = now();

            $reversal = StockLedgerEntry::create([
                'batch_id' => $entry->batch_id,
                'storage_location_id' => $entry->storage_location_id,
                'type' => 'reversal',
                'liters' => -1 * (float) $entry->liters,
                'kg' => -1 * (float) $entry->kg,
                'entry_date' => $entryDate,
                'recorded_at' => $now,
                'category' => $entry->category,
                'reason' => trim($reason),
                'reverses_entry_id' => $entry->id,
                'period_close_id' => null,
                'source' => 'reversal',
                'created_by' => $actorUserId,
                'created_at' => $now,
            ]);

            if ($entry->batch_id) {
                $this->syncDepletedStatus(Batch::findOrFail($entry->batch_id), $actorUserId, $now);
            }

            $this->auditService->log(
                actorUserId: $actorUserId,
                action: 'stock_entry_reversed',
                entityType: 'stock_ledger_entry',
                entityId: $reversal->id,
                metadata: [
                    'reverses_entry_id' => $entry->id,
                    'batch_id' => $entry->batch_id,
                    'liters' => $reversal->liters,
                    'reason' => trim($reason),
                ],
                ipAddress: $ipAddress
            );

            return $reversal;
        });
    }

    /**
     * Closes a period and allocates physical-count variances proportionally across active batches (FR-F06).
     *
     * @param  array<int|string, float|string|null>  $physicalCountsByLocationId
     */
    public function closePeriod(
        string $periodStart,
        string $periodEnd,
        array $physicalCountsByLocationId,
        int $actorUserId,
        ?string $notes = null,
        ?string $ipAddress = null
    ): StockPeriodClose {
        return DB::transaction(function () use ($periodStart, $periodEnd, $physicalCountsByLocationId, $actorUserId, $notes, $ipAddress) {
            if ($periodStart > $periodEnd) {
                throw ValidationException::withMessages(['period_start' => 'Period start must be before period end.']);
            }

            $overlap = StockPeriodClose::query()
                ->where('period_start', '<=', $periodEnd)
                ->where('period_end', '>=', $periodStart)
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['period_start' => 'This period overlaps an already closed period.']);
            }

            $now = now();
            $close = StockPeriodClose::create([
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'notes' => $notes ? trim($notes) : null,
                'closed_by' => $actorUserId,
                'closed_at' => $now,
                'created_at' => $now,
            ]);

            $oilLocations = StorageLocation::where('type', '!=', 'sample_store')->orderBy('id')->get();
            foreach ($oilLocations as $loc) {
                $bookLiters = round((float) StockLedgerEntry::where('storage_location_id', $loc->id)
                    ->where('entry_date', '<=', $periodEnd)
                    ->sum('liters'), 4);

                $rawPhysical = $physicalCountsByLocationId[$loc->id] ?? null;
                $physicalLiters = ($rawPhysical !== null && $rawPhysical !== '')
                    ? round((float) $rawPhysical, 4)
                    : $bookLiters;

                $variance = round($physicalLiters - $bookLiters, 4);
                $adjEntryId = null;

                if (abs($variance) > 0.0001) {
                    $activeBatches = $this->activeBatchesInLocation($loc->id);
                    if (empty($activeBatches)) {
                        $adj = StockLedgerEntry::create([
                            'batch_id' => null,
                            'storage_location_id' => $loc->id,
                            'type' => 'adjustment',
                            'liters' => $variance,
                            'kg' => round($variance * CollectionEvent::UCO_DENSITY_KG_PER_LITER, 4),
                            'entry_date' => $periodEnd,
                            'recorded_at' => $now,
                            'category' => null,
                            'reason' => "Period close variance ({$periodStart} to {$periodEnd}).",
                            'reverses_entry_id' => null,
                            'period_close_id' => $close->id,
                            'source' => 'period_close',
                            'created_by' => $actorUserId,
                            'created_at' => $now,
                        ]);
                        $adjEntryId = $adj->id;
                    } else {
                        $totalActive = array_sum(array_column($activeBatches, 'liters'));
                        $allocatedSum = 0.0;
                        $count = count($activeBatches);

                        foreach ($activeBatches as $idx => $ab) {
                            $share = ($idx === $count - 1)
                                ? round($variance - $allocatedSum, 4)
                                : round($variance * ($ab['liters'] / $totalActive), 4);
                            $allocatedSum += $share;

                            $adj = StockLedgerEntry::create([
                                'batch_id' => $ab['batch']->id,
                                'storage_location_id' => $loc->id,
                                'type' => 'adjustment',
                                'liters' => $share,
                                'kg' => round($share * $ab['density'], 4),
                                'entry_date' => $periodEnd,
                                'recorded_at' => $now,
                                'category' => null,
                                'reason' => "Period close variance ({$periodStart} to {$periodEnd}).",
                                'reverses_entry_id' => null,
                                'period_close_id' => $close->id,
                                'source' => 'period_close',
                                'created_by' => $actorUserId,
                                'created_at' => $now,
                            ]);
                            $adjEntryId ??= $adj->id;
                            $this->syncDepletedStatus($ab['batch']->fresh(), $actorUserId, $now);
                        }
                    }
                }

                StockPeriodCloseLine::create([
                    'period_close_id' => $close->id,
                    'storage_location_id' => $loc->id,
                    'book_liters' => $bookLiters,
                    'physical_liters' => $physicalLiters,
                    'variance_liters' => $variance,
                    'adjustment_entry_id' => $adjEntryId,
                    'created_at' => $now,
                ]);
            }

            $this->auditService->log(
                actorUserId: $actorUserId,
                action: 'stock_period_closed',
                entityType: 'stock_period_close',
                entityId: $close->id,
                metadata: [
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                ],
                ipAddress: $ipAddress
            );

            return $close;
        });
    }

    /**
     * @return array{liters: float, kg: float}
     */
    public function batchBalance(int $batchId): array
    {
        $row = StockLedgerEntry::query()
            ->where('batch_id', $batchId)
            ->selectRaw('COALESCE(SUM(liters), 0) as total_liters, COALESCE(SUM(kg), 0) as total_kg')
            ->first();

        return [
            'liters' => max(0.0, round((float) ($row?->total_liters ?? 0), 4)),
            'kg' => max(0.0, round((float) ($row?->total_kg ?? 0), 4)),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function summaryByLocation(?string $from = null, ?string $to = null): array
    {
        $fromDate = $from ?: now()->startOfMonth()->toDateString();
        $toDate = $to ?: now()->endOfMonth()->toDateString();
        $locations = StorageLocation::where('type', '!=', 'sample_store')->orderBy('name')->get();

        $rows = [];
        foreach ($locations as $loc) {
            $opening = round((float) StockLedgerEntry::where('storage_location_id', $loc->id)
                ->where('entry_date', '<', $fromDate)
                ->sum('liters'), 2);

            $periodEntries = StockLedgerEntry::where('storage_location_id', $loc->id)
                ->whereBetween('entry_date', [$fromDate, $toDate])
                ->get(['type', 'liters']);

            $in = round((float) $periodEntries->where('type', 'in')->sum('liters'), 2);
            $losses = round(abs((float) $periodEntries->where('type', 'loss')->sum('liters')), 2);
            $shipped = round(abs((float) $periodEntries->where('type', 'shipped_out')->sum('liters')), 2);
            $adj = round((float) $periodEntries->whereIn('type', ['adjustment', 'reversal'])->sum('liters'), 2);
            $closing = round($opening + $in - $losses - $shipped + $adj, 2);
            $denom = $opening + $in;

            $rows[] = [
                'location' => $loc,
                'opening' => $opening,
                'in' => $in,
                'losses' => $losses,
                'shipped' => $shipped,
                'adjustments' => $adj,
                'closing' => $closing,
                'loss_pct' => $denom > 0 ? round(($losses / $denom) * 100, 2) : 0.0,
            ];
        }

        return $rows;
    }

    private function assertPeriodOpen(string $entryDate): void
    {
        $closed = StockPeriodClose::query()
            ->where('period_start', '<=', $entryDate)
            ->where('period_end', '>=', $entryDate)
            ->exists();

        if ($closed) {
            throw ValidationException::withMessages([
                'entry_date' => "Date {$entryDate} falls inside a closed accounting period.",
            ]);
        }
    }

    private function syncDepletedStatus(Batch $batch, int $actorUserId, \Carbon\CarbonInterface $now): void
    {
        $bal = $this->batchBalance($batch->id);
        $currentStatus = $batch->latestStatusHistory()->value('status') ?? 'in_storage';

        if ($bal['liters'] <= 0.0001 && $currentStatus !== 'depleted') {
            BatchStatusHistory::create([
                'batch_id' => $batch->id,
                'status' => 'depleted',
                'changed_by' => $actorUserId,
                'note' => 'Batch stock balance reached 0.00 L.',
                'created_at' => $now,
            ]);
        } elseif ($bal['liters'] > 0.0001 && $currentStatus === 'depleted') {
            $hasLab = $batch->labResults()->whereDoesntHave('supersededBy')->exists();
            BatchStatusHistory::create([
                'batch_id' => $batch->id,
                'status' => $hasLab ? 'lab_tested' : 'in_storage',
                'changed_by' => $actorUserId,
                'note' => 'Batch stock balance restored above zero.',
                'created_at' => $now,
            ]);
        }
    }

    /**
     * @return array<int, array{batch: Batch, liters: float, density: float}>
     */
    private function activeBatchesInLocation(int $locationId): array
    {
        $batches = Batch::with('latestEffectiveResult')->get();
        $active = [];
        foreach ($batches as $b) {
            $locId = (int) ($b->latestEffectiveResult?->storage_location_id ?? $b->storage_location_id);
            if ($locId !== $locationId) {
                continue;
            }
            $bal = $this->batchBalance($b->id);
            if ($bal['liters'] > 0.0001) {
                $active[] = [
                    'batch' => $b,
                    'liters' => $bal['liters'],
                    'density' => $bal['liters'] > 0 ? ($bal['kg'] / $bal['liters']) : CollectionEvent::UCO_DENSITY_KG_PER_LITER,
                ];
            }
        }
        usort($active, fn ($a, $b) => $a['liters'] <=> $b['liters']);

        return $active;
    }
}
