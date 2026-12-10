<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\BatchCollection;
use App\Models\BatchCorrection;
use App\Models\BatchCorrectionLine;
use App\Models\BatchEffectiveResult;
use App\Models\BatchStatusHistory;
use App\Models\BatchVendorSummary;
use App\Models\CollectionEvent;
use App\Models\StorageLocation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BatchService
{
    public function __construct(
        private readonly BatchQualityCalculator $calculator,
        private readonly AuditService $auditService,
    ) {}

    /**
     * Effective collections query with remaining unallocated liters subquery (FR-A02).
     *
     * @param  array<string, mixed>  $filters
     */
    public function eligibleCollectionsQuery(array $filters = []): Builder
    {
        $allocatedSql = '(SELECT COALESCE(SUM(bc.liters_allocated), 0) FROM batch_collections bc WHERE bc.collection_event_id = collection_events.id) '
            . '+ (SELECT COALESCE(SUM(bcl.liters_delta), 0) FROM batch_correction_lines bcl WHERE bcl.collection_event_id = collection_events.id)';

        $query = CollectionEvent::query()
            ->with(['vendor', 'collector', 'container', 'confirmation'])
            ->whereDoesntHave('supersededBy')
            ->select('collection_events.*')
            ->selectRaw("({$allocatedSql}) as allocated_liters")
            ->selectRaw("(collection_events.volume_liters - ({$allocatedSql})) as remaining_liters")
            ->whereRaw("(collection_events.volume_liters - ({$allocatedSql})) > 0.0001");

        if (! empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $query->where(function ($q) use ($term) {
                $q->where('collection_events.client_event_uuid', 'like', "%{$term}%")
                    ->orWhereHas('vendor', function ($vq) use ($term) {
                        $vq->where('name', 'like', "%{$term}%")
                            ->orWhere('vendor_code', 'like', "%{$term}%");
                    })
                    ->orWhereHas('collector', fn ($cq) => $cq->where('name', 'like', "%{$term}%"));
                if (ctype_digit($term)) {
                    $q->orWhere('collection_events.id', (int) $term);
                }
            });
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('collected_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('collected_at', '<=', $filters['date_to']);
        }
        if (! empty($filters['vendor_id'])) {
            $query->where('vendor_id', (int) $filters['vendor_id']);
        }
        if (! empty($filters['tier'])) {
            $query->whereHas('vendor', fn ($vq) => $vq->where('tier', $filters['tier']));
        }
        if (! empty($filters['collector_id'])) {
            $query->where('collector_id', (int) $filters['collector_id']);
        }
        if (isset($filters['ffa_min']) && $filters['ffa_min'] !== '') {
            $query->where('field_ffa_percent', '>=', (float) $filters['ffa_min']);
        }
        if (isset($filters['ffa_max']) && $filters['ffa_max'] !== '') {
            $query->where('field_ffa_percent', '<=', (float) $filters['ffa_max']);
        }
        if (isset($filters['miu_min']) && $filters['miu_min'] !== '') {
            $query->where('field_miu_percent', '>=', (float) $filters['miu_min']);
        }
        if (isset($filters['miu_max']) && $filters['miu_max'] !== '') {
            $query->where('field_miu_percent', '<=', (float) $filters['miu_max']);
        }
        if (! empty($filters['gps_mismatch'])) {
            $query->where('gps_mismatch_flag', true);
        }
        if (! empty($filters['over_volume'])) {
            $query->where('volume_above_expected_flag', true);
        }
        if (! empty($filters['weighbridge_mismatch'])) {
            $query->where('weighbridge_mismatch_flag', true);
        }
        if (! empty($filters['iscc_status'])) {
            $query->whereHas('vendor', fn ($vq) => $vq->where('iscc_declaration_status', $filters['iscc_status']));
        }
        if (! empty($filters['confirmation_status'])) {
            $status = $filters['confirmation_status'];
            if ($status === 'none') {
                $query->whereDoesntHave('confirmation');
            } else {
                $query->whereHas('confirmation', fn ($cq) => $cq->where('status', $status));
            }
        }

        return $query->orderByDesc('collected_at')->orderByDesc('id');
    }

    /**
     * Computes remaining unallocated liters for a specific CollectionEvent.
     */
    public function remainingLitersForEvent(CollectionEvent $event): float
    {
        $baseAllocated = (float) BatchCollection::where('collection_event_id', $event->id)->sum('liters_allocated');
        $deltaAllocated = (float) BatchCorrectionLine::where('collection_event_id', $event->id)->sum('liters_delta');

        return max(0.0, round((float) $event->volume_liters - ($baseAllocated + $deltaAllocated), 4));
    }

    /**
     * Current stock liters already allocated to a storage location across active effective batches.
     */
    public function currentLitersInLocation(int $locationId): float
    {
        $batches = Batch::query()
            ->with('latestEffectiveResult')
            ->get()
            ->filter(fn (Batch $b) => ($b->latestEffectiveResult?->storage_location_id ?? $b->storage_location_id) === $locationId);

        return (float) $batches->sum(fn (Batch $b) => (float) ($b->latestEffectiveResult?->total_liters ?? $b->total_liters));
    }

    /**
     * Validates allocations & produces the review preview payload (FR-A09, FR-B08).
     *
     * @param  array<int, array{liters: float|string, disputed_acknowledged?: bool}>  $allocationsMap  keyed by collection_event_id
     * @return array<string, mixed>
     */
    public function buildPreview(
        array $allocationsMap,
        int $storageLocationId,
        string $mode,
        ?string $notes = null,
        bool $lockRows = false
    ): array {
        $location = StorageLocation::find($storageLocationId);
        if (! $location || ! $location->is_active) {
            throw ValidationException::withMessages([
                'storage_location_id' => 'Selected storage location is inactive or does not exist.',
            ]);
        }

        if ($location->type === 'sample_store') {
            throw ValidationException::withMessages([
                'storage_location_id' => 'A Sample Store location cannot hold bulk oil batches.',
            ]);
        }

        if (empty($allocationsMap)) {
            throw ValidationException::withMessages([
                'collections' => 'Select at least one eligible collection event to create a batch.',
            ]);
        }

        $ids = array_map('intval', array_keys($allocationsMap));
        $query = CollectionEvent::query()
            ->with(['vendor', 'collector', 'container', 'confirmation', 'supersededBy'])
            ->whereIn('id', $ids);

        if ($lockRows) {
            $query->lockForUpdate();
        }

        /** @var Collection<int, CollectionEvent> $events */
        $events = $query->get()->keyBy('id');

        $calcItems = [];
        $lineSnapshots = [];
        $disputedCount = 0;

        foreach ($allocationsMap as $rawId => $spec) {
            $eventId = (int) $rawId;
            $event = $events->get($eventId);
            if (! $event) {
                throw ValidationException::withMessages([
                    'collections' => "Collection #{$eventId} could not be found.",
                ]);
            }
            if ($event->supersededBy !== null) {
                throw ValidationException::withMessages([
                    "allocations.{$eventId}.liters" => "Collection #{$eventId} was superseded by a Phase 1 correction and cannot be batched.",
                ]);
            }

            $rawLiters = (string) ($spec['liters'] ?? '');
            if (! is_numeric($rawLiters)) {
                throw ValidationException::withMessages([
                    "allocations.{$eventId}.liters" => "Enter a valid number of litres for Collection #{$eventId}.",
                ]);
            }
            if (preg_match('/^\d+(\.\d{1,2})?$/', trim($rawLiters)) !== 1) {
                throw ValidationException::withMessages([
                    "allocations.{$eventId}.liters" => "Litres for Collection #{$eventId} must be positive with at most 2 decimals.",
                ]);
            }

            $liters = round((float) $rawLiters, 4);
            if ($liters <= 0) {
                throw ValidationException::withMessages([
                    "allocations.{$eventId}.liters" => "Litres for Collection #{$eventId} must be greater than zero.",
                ]);
            }

            $remaining = $this->remainingLitersForEvent($event);
            if ($liters - $remaining > 0.0001) {
                throw ValidationException::withMessages([
                    "allocations.{$eventId}.liters" => "Litres no longer available for Collection #{$eventId} (remaining: " . number_format($remaining, 2) . ' L).',
                ]);
            }

            $confirmationStatus = $event->confirmation?->status ?? 'none';
            $disputedAcknowledged = ! empty($spec['disputed_acknowledged']);
            if ($confirmationStatus === 'disputed') {
                $disputedCount++;
                if (! $disputedAcknowledged) {
                    throw ValidationException::withMessages([
                        "allocations.{$eventId}.disputed_acknowledged" => "Collection #{$eventId} is marked Disputed by the vendor — tick acknowledgement to include it.",
                    ]);
                }
            }

            $vendor = $event->vendor;
            $density = ($event->density_used !== null && $event->density_used > 0)
                ? (float) $event->density_used
                : CollectionEvent::UCO_DENSITY_KG_PER_LITER;

            $isFullAllocation = abs($liters - (float) $event->volume_liters) <= 0.0001;
            $kg = ($isFullAllocation && $event->volume_kg !== null)
                ? round((float) $event->volume_kg, 4)
                : round($liters * $density, 4);

            $isccStatus = (string) ($vendor->iscc_declaration_status ?? 'none');
            if ($vendor->isIsccExpired()) {
                $isccStatus = 'expired';
            }

            $item = [
                'collection_event_id' => $event->id,
                'vendor_id' => $vendor->id,
                'vendor_code' => $vendor->vendor_code,
                'vendor_name' => $vendor->name,
                'vendor_tier' => $vendor->tier,
                'has_animal_origin' => (bool) $vendor->has_animal_origin,
                'iscc_status' => $isccStatus,
                'liters' => $liters,
                'kg' => $kg,
                'density_used' => $density,
                'weighbridge_kg' => $event->weighbridge_kg,
                'field_ffa_percent' => $event->field_ffa_percent,
                'field_miu_percent' => $event->field_miu_percent,
                'gps_mismatch_flag' => (bool) $event->gps_mismatch_flag,
                'volume_above_expected_flag' => (bool) $event->volume_above_expected_flag,
                'weighbridge_mismatch_flag' => (bool) $event->weighbridge_mismatch_flag,
                'disputed_acknowledged' => $disputedAcknowledged,
                'confirmation_status' => $confirmationStatus,
                'collected_at' => $event->collected_at,
                'collector_name' => $event->collector?->name ?? '-',
                'container_qr' => $event->container?->qr_code ?? '-',
            ];

            $calcItems[] = $item;
            $lineSnapshots[] = $item;
        }

        $calc = $this->calculator->calculate($calcItems);
        $calc['flags']['disputed_count'] = $disputedCount;

        $capacityWarning = null;
        if ($location->capacity_liters !== null && $location->capacity_liters > 0) {
            $existingInLoc = $this->currentLitersInLocation($location->id);
            $projectedInLoc = $existingInLoc + $calc['total_liters'];
            if ($projectedInLoc > $location->capacity_liters) {
                $capacityWarning = sprintf(
                    'Location "%s" capacity is %s L. Current stock (%s L) + this batch (%s L) = %s L (exceeds capacity by %s L).',
                    $location->name,
                    number_format($location->capacity_liters, 2),
                    number_format($existingInLoc, 2),
                    number_format($calc['total_liters'], 2),
                    number_format($projectedInLoc, 2),
                    number_format($projectedInLoc - $location->capacity_liters, 2)
                );
            }
        }

        return [
            'mode' => in_array($mode, Batch::MODES, true) ? $mode : 'segregated',
            'location' => $location,
            'notes' => $notes,
            'lines' => $lineSnapshots,
            'summary' => $calc,
            'capacity_warning' => $capacityWarning,
        ];
    }

    /**
     * Atomically creates a batch, snapshot lineage, vendor summaries, status history,
     * initial effective result, and audit log (FR-A05, FR-A08, FR-A12, FR-B08).
     *
     * @param  array<int, array{liters: float|string, disputed_acknowledged?: bool}>  $allocationsMap
     */
    public function createBatch(
        array $allocationsMap,
        int $storageLocationId,
        string $mode,
        int $actorUserId,
        ?string $notes = null,
        ?string $ipAddress = null
    ): Batch {
        return DB::transaction(function () use ($allocationsMap, $storageLocationId, $mode, $actorUserId, $notes, $ipAddress) {
            $preview = $this->buildPreview($allocationsMap, $storageLocationId, $mode, $notes, lockRows: true);
            $summary = $preview['summary'];
            $now = now();

            $batch = Batch::create([
                'batch_code' => $this->nextBatchCode((int) $now->format('Y')),
                'mode' => $preview['mode'],
                'storage_location_id' => $preview['location']->id,
                'total_liters' => $summary['total_liters'],
                'total_kg' => $summary['total_kg'],
                'collection_count' => $summary['collection_count'],
                'vendor_count' => $summary['vendor_count'],
                'has_animal_origin' => $summary['has_animal_origin'],
                'weighted_ffa' => $summary['weighted_ffa'],
                'weighted_miu' => $summary['weighted_miu'],
                'readings_missing_pct' => $summary['readings_missing_pct'],
                'notes' => $notes,
                'created_by' => $actorUserId,
                'created_at' => $now,
            ]);

            foreach ($preview['lines'] as $line) {
                BatchCollection::create([
                    'batch_id' => $batch->id,
                    'collection_event_id' => $line['collection_event_id'],
                    'vendor_id' => $line['vendor_id'],
                    'vendor_code_snapshot' => $line['vendor_code'],
                    'vendor_name_snapshot' => $line['vendor_name'],
                    'vendor_tier_snapshot' => $line['vendor_tier'],
                    'has_animal_origin_snapshot' => $line['has_animal_origin'],
                    'iscc_status_snapshot' => $line['iscc_status'],
                    'liters_allocated' => $line['liters'],
                    'kg_allocated' => $line['kg'],
                    'density_used' => $line['density_used'],
                    'weighbridge_kg' => $line['weighbridge_kg'],
                    'field_ffa_percent' => $line['field_ffa_percent'],
                    'field_miu_percent' => $line['field_miu_percent'],
                    'gps_mismatch_flag' => $line['gps_mismatch_flag'],
                    'volume_above_expected_flag' => $line['volume_above_expected_flag'],
                    'weighbridge_mismatch_flag' => $line['weighbridge_mismatch_flag'],
                    'disputed_acknowledged' => $line['disputed_acknowledged'],
                    'created_at' => $now,
                ]);
            }

            foreach ($summary['vendor_summaries'] as $vRow) {
                BatchVendorSummary::create([
                    'batch_id' => $batch->id,
                    'vendor_id' => $vRow['vendor_id'],
                    'vendor_code_snapshot' => $vRow['vendor_code_snapshot'],
                    'vendor_name_snapshot' => $vRow['vendor_name_snapshot'],
                    'vendor_tier_snapshot' => $vRow['vendor_tier_snapshot'],
                    'has_animal_origin_snapshot' => $vRow['has_animal_origin_snapshot'],
                    'liters' => $vRow['liters'],
                    'kg' => $vRow['kg'],
                    'share_pct' => $vRow['share_pct'],
                    'weighted_ffa' => $vRow['weighted_ffa'],
                    'weighted_miu' => $vRow['weighted_miu'],
                    'readings_missing_pct' => $vRow['readings_missing_pct'],
                    'created_at' => $now,
                ]);
            }

            BatchStatusHistory::create([
                'batch_id' => $batch->id,
                'status' => 'in_storage',
                'changed_by' => $actorUserId,
                'note' => 'Batch created and placed in ' . $preview['location']->name . '.',
                'created_at' => $now,
            ]);

            BatchEffectiveResult::create([
                'batch_id' => $batch->id,
                'batch_correction_id' => null,
                'storage_location_id' => $preview['location']->id,
                'total_liters' => $summary['total_liters'],
                'total_kg' => $summary['total_kg'],
                'collection_count' => $summary['collection_count'],
                'vendor_count' => $summary['vendor_count'],
                'has_animal_origin' => $summary['has_animal_origin'],
                'weighted_ffa' => $summary['weighted_ffa'],
                'weighted_miu' => $summary['weighted_miu'],
                'readings_missing_pct' => $summary['readings_missing_pct'],
                'effective_vendor_summaries_json' => $summary['vendor_summaries'],
                'created_at' => $now,
            ]);

            $this->auditService->log(
                actorUserId: $actorUserId,
                action: 'batch_created',
                entityType: 'batch',
                entityId: $batch->id,
                metadata: [
                    'batch_code' => $batch->batch_code,
                    'mode' => $batch->mode,
                    'storage_location_id' => $preview['location']->id,
                    'storage_location_name' => $preview['location']->name,
                    'total_liters' => $summary['total_liters'],
                    'total_kg' => $summary['total_kg'],
                    'collection_count' => $summary['collection_count'],
                    'vendor_count' => $summary['vendor_count'],
                    'has_animal_origin' => $summary['has_animal_origin'],
                    'weighted_ffa' => $summary['weighted_ffa'],
                    'weighted_miu' => $summary['weighted_miu'],
                ],
                ipAddress: $ipAddress
            );

            app(StockLedgerService::class)->recordBatchIn(
                batch: $batch,
                storageLocationId: $preview['location']->id,
                liters: (float) $summary['total_liters'],
                kg: (float) $summary['total_kg'],
                actorUserId: $actorUserId,
                entryDate: $now->toDateString()
            );

            return $batch;
        });
    }

    /**
     * Computes current effective lineage rows for a batch after all corrections (FR-A18).
     *
     * @return array<int, array<string, mixed>>
     */
    public function effectiveLineageRows(Batch $batch): array
    {
        $batch->loadMissing(['batchCollections.collectionEvent.supersededBy', 'batchCollections.collectionEvent.collector', 'batchCollections.collectionEvent.container', 'corrections.lines']);

        $deltasByCollection = [];
        foreach ($batch->corrections as $corr) {
            foreach ($corr->lines as $line) {
                $cid = (int) $line->collection_event_id;
                $deltasByCollection[$cid] = ($deltasByCollection[$cid] ?? 0.0) + (float) $line->liters_delta;
            }
        }

        $rows = [];
        foreach ($batch->batchCollections as $bc) {
            $cid = (int) $bc->collection_event_id;
            $delta = $deltasByCollection[$cid] ?? 0.0;
            $effectiveLiters = round((float) $bc->liters_allocated + $delta, 4);
            $effectiveKg = round($effectiveLiters * (float) $bc->density_used, 4);
            if ($effectiveLiters > 0.0001 && abs($effectiveLiters - (float) $bc->liters_allocated) <= 0.0001) {
                $effectiveKg = (float) $bc->kg_allocated;
            }

            $rows[] = [
                'batch_collection' => $bc,
                'collection_event_id' => $cid,
                'vendor_id' => $bc->vendor_id,
                'vendor_code' => $bc->vendor_code_snapshot,
                'vendor_name' => $bc->vendor_name_snapshot,
                'vendor_tier' => $bc->vendor_tier_snapshot,
                'has_animal_origin' => (bool) $bc->has_animal_origin_snapshot,
                'iscc_status' => $bc->iscc_status_snapshot,
                'original_liters' => (float) $bc->liters_allocated,
                'original_kg' => (float) $bc->kg_allocated,
                'liters' => max(0.0, $effectiveLiters),
                'kg' => max(0.0, $effectiveKg),
                'density_used' => (float) $bc->density_used,
                'weighbridge_kg' => $bc->weighbridge_kg,
                'field_ffa_percent' => $bc->field_ffa_percent,
                'field_miu_percent' => $bc->field_miu_percent,
                'gps_mismatch_flag' => (bool) $bc->gps_mismatch_flag,
                'volume_above_expected_flag' => (bool) $bc->volume_above_expected_flag,
                'weighbridge_mismatch_flag' => (bool) $bc->weighbridge_mismatch_flag,
                'disputed_acknowledged' => (bool) $bc->disputed_acknowledged,
                'is_removed' => $effectiveLiters <= 0.0001,
                'is_source_superseded' => $bc->collectionEvent?->supersededBy !== null,
                'superseded_at' => $bc->collectionEvent?->supersededBy?->created_at,
                'superseded_by_id' => $bc->collectionEvent?->supersededBy?->id,
            ];
        }

        return $rows;
    }

    /**
     * Checks whether a batched source collection received a Phase 1 correction
     * that has not yet been acknowledged via batch correction / source_reviewed (FR-A19).
     *
     * @return array<int, array<string, mixed>>
     */
    public function pendingSourceCorrections(Batch $batch): array
    {
        $rows = $this->effectiveLineageRows($batch);
        $relevantCorrections = $batch->corrections
            ->whereIn('type', ['source_reviewed', 'remove_collection', 'change_liters']);

        $pending = [];
        foreach ($rows as $row) {
            if ($row['is_removed'] || ! $row['is_source_superseded']) {
                continue;
            }

            $cid = (int) $row['collection_event_id'];
            $supAt = $row['superseded_at'];

            $matchedCorr = $relevantCorrections
                ->filter(function ($corr) use ($cid) {
                    if ($corr->lines->contains('collection_event_id', $cid)) {
                        return true;
                    }

                    return $corr->type === 'source_reviewed' && $corr->lines->isEmpty();
                })
                ->sortByDesc('id')
                ->first();

            if ($matchedCorr === null) {
                $pending[] = $row;
                continue;
            }

            if ($supAt && $matchedCorr->created_at && $supAt->gt($matchedCorr->created_at)) {
                $pending[] = $row;
            }
        }

        return $pending;
    }

    /**
     * Records an append-only BatchCorrection and appends a new BatchEffectiveResult snapshot (FR-A17..A20, FR-B06).
     *
     * @param  array<string, mixed>  $payload
     */
    public function applyCorrection(
        Batch $batch,
        array $payload,
        int $actorUserId,
        ?string $ipAddress = null
    ): BatchCorrection {
        return DB::transaction(function () use ($batch, $payload, $actorUserId, $ipAddress) {
            $type = (string) ($payload['type'] ?? 'other');
            if (! in_array($type, BatchCorrection::TYPES, true)) {
                throw ValidationException::withMessages(['type' => 'Invalid batch correction type.']);
            }

            $reason = trim((string) ($payload['reason'] ?? ''));
            if (mb_strlen($reason) < 5) {
                throw ValidationException::withMessages(['reason' => 'Correction reason is required (min 5 characters).']);
            }

            $effectiveRows = collect($this->effectiveLineageRows($batch))->keyBy('collection_event_id');
            $currentEffective = $batch->latestEffectiveResult;
            $effectiveLocationId = $currentEffective?->storage_location_id ?? $batch->storage_location_id;
            $newLocationId = $effectiveLocationId;

            $lineInserts = [];

            if ($type === 'change_storage_location') {
                $targetLocId = (int) ($payload['new_storage_location_id'] ?? 0);
                $loc = StorageLocation::find($targetLocId);
                if (! $loc || ! $loc->is_active || $loc->type === 'sample_store') {
                    throw ValidationException::withMessages([
                        'new_storage_location_id' => 'Choose an active oil storage location.',
                    ]);
                }
                if ($loc->id === $effectiveLocationId) {
                    throw ValidationException::withMessages([
                        'new_storage_location_id' => 'New storage location matches the current storage location.',
                    ]);
                }
                $newLocationId = $loc->id;
            } elseif ($type === 'remove_collection') {
                $targetCollectionId = (int) ($payload['collection_event_id'] ?? 0);
                $row = $effectiveRows->get($targetCollectionId);
                if (! $row || $row['is_removed']) {
                    throw ValidationException::withMessages([
                        'collection_event_id' => 'Selected collection is not active in this batch.',
                    ]);
                }
                $activeCount = $effectiveRows->filter(fn ($r) => ! $r['is_removed'])->count();
                if ($activeCount <= 1) {
                    throw ValidationException::withMessages([
                        'collection_event_id' => 'A batch cannot have zero active collections after removal.',
                    ]);
                }

                $deltaLiters = -1 * (float) $row['liters'];
                $deltaKg = -1 * (float) $row['kg'];
                $lineInserts[] = [
                    'collection_event_id' => $targetCollectionId,
                    'liters_delta' => round($deltaLiters, 4),
                    'kg_delta' => round($deltaKg, 4),
                ];
            } elseif ($type === 'change_liters') {
                $targetCollectionId = (int) ($payload['collection_event_id'] ?? 0);
                $row = $effectiveRows->get($targetCollectionId);
                if (! $row || $row['is_removed']) {
                    throw ValidationException::withMessages([
                        'collection_event_id' => 'Selected collection is not active in this batch.',
                    ]);
                }

                $rawNewLiters = trim((string) ($payload['new_liters'] ?? ''));
                if (preg_match('/^\d+(\.\d{1,2})?$/', $rawNewLiters) !== 1 || (float) $rawNewLiters <= 0) {
                    throw ValidationException::withMessages([
                        'new_liters' => 'New litres must be positive with at most 2 decimals.',
                    ]);
                }
                $newLiters = round((float) $rawNewLiters, 4);
                $deltaLiters = round($newLiters - (float) $row['liters'], 4);
                if (abs($deltaLiters) <= 0.0001) {
                    throw ValidationException::withMessages([
                        'new_liters' => 'New litres must differ from current allocated litres.',
                    ]);
                }

                if ($deltaLiters > 0) {
                    $event = CollectionEvent::query()->whereKey($targetCollectionId)->lockForUpdate()->firstOrFail();
                    $remaining = $this->remainingLitersForEvent($event);
                    if ($deltaLiters - $remaining > 0.0001) {
                        throw ValidationException::withMessages([
                            'new_liters' => 'Only ' . number_format($remaining, 2) . ' additional litres remain on this collection.',
                        ]);
                    }
                }

                $deltaKg = round($deltaLiters * (float) $row['density_used'], 4);
                $lineInserts[] = [
                    'collection_event_id' => $targetCollectionId,
                    'liters_delta' => $deltaLiters,
                    'kg_delta' => $deltaKg,
                ];
            } elseif ($type === 'source_reviewed') {
                $targetCollectionId = (int) ($payload['collection_event_id'] ?? 0);
                if ($targetCollectionId > 0) {
                    $row = $effectiveRows->get($targetCollectionId);
                    if (! $row || $row['is_removed']) {
                        throw ValidationException::withMessages([
                            'collection_event_id' => 'Selected collection is not active in this batch.',
                        ]);
                    }
                    $lineInserts[] = [
                        'collection_event_id' => $targetCollectionId,
                        'liters_delta' => 0.0,
                        'kg_delta' => 0.0,
                    ];
                } else {
                    foreach ($effectiveRows as $row) {
                        if (! $row['is_removed'] && $row['is_source_superseded']) {
                            $lineInserts[] = [
                                'collection_event_id' => (int) $row['collection_event_id'],
                                'liters_delta' => 0.0,
                                'kg_delta' => 0.0,
                            ];
                        }
                    }
                }
            }

            $now = now();
            $correction = BatchCorrection::create([
                'batch_id' => $batch->id,
                'type' => $type,
                'new_storage_location_id' => $type === 'change_storage_location' ? $newLocationId : null,
                'reason' => $reason,
                'created_by' => $actorUserId,
                'created_at' => $now,
            ]);

            foreach ($lineInserts as $li) {
                BatchCorrectionLine::create([
                    'batch_correction_id' => $correction->id,
                    'collection_event_id' => $li['collection_event_id'],
                    'liters_delta' => $li['liters_delta'],
                    'kg_delta' => $li['kg_delta'],
                    'created_at' => $now,
                ]);
            }

            // Recompute effective result from all stored lineage + corrections (FR-B06).
            $freshBatch = $batch->fresh();
            $updatedActiveItems = array_values(array_filter(
                $this->effectiveLineageRows($freshBatch),
                fn ($r) => ! $r['is_removed']
            ));
            $recalc = $this->calculator->calculate($updatedActiveItems);

            BatchEffectiveResult::create([
                'batch_id' => $batch->id,
                'batch_correction_id' => $correction->id,
                'storage_location_id' => $newLocationId,
                'total_liters' => $recalc['total_liters'],
                'total_kg' => $recalc['total_kg'],
                'collection_count' => $recalc['collection_count'],
                'vendor_count' => $recalc['vendor_count'],
                'has_animal_origin' => $recalc['has_animal_origin'],
                'weighted_ffa' => $recalc['weighted_ffa'],
                'weighted_miu' => $recalc['weighted_miu'],
                'readings_missing_pct' => $recalc['readings_missing_pct'],
                'effective_vendor_summaries_json' => $recalc['vendor_summaries'],
                'created_at' => $now,
            ]);

            $this->auditService->log(
                actorUserId: $actorUserId,
                action: 'batch_corrected',
                entityType: 'batch',
                entityId: $batch->id,
                metadata: [
                    'batch_code' => $batch->batch_code,
                    'correction_id' => $correction->id,
                    'type' => $type,
                    'reason' => $reason,
                    'lines' => $lineInserts,
                    'effective_total_liters' => $recalc['total_liters'],
                    'effective_storage_location_id' => $newLocationId,
                ],
                ipAddress: $ipAddress
            );

            return $correction;
        });
    }

    private function nextBatchCode(int $year): string
    {
        $prefix = "BAT-{$year}-";
        $latest = Batch::query()
            ->where('batch_code', 'like', "{$prefix}%")
            ->lockForUpdate()
            ->orderByDesc('batch_code')
            ->value('batch_code');

        $nextSeq = 1;
        if (is_string($latest) && preg_match('/^BAT-\d{4}-(\d+)$/', $latest, $m)) {
            $nextSeq = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }
}
