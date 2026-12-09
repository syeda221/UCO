<?php

namespace App\Services;

use App\Models\BatchVendorSummary;
use App\Models\CollectionEvent;
use App\Models\LabResult;
use App\Models\Vendor;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class VendorHistoryService
{
    /**
     * @return array<string, mixed>
     */
    public function buildHistory(
        Vendor $vendor,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        string $grouping = 'month'
    ): array {
        $grouping = $grouping === 'week' ? 'week' : 'month';
        $to = $dateTo ? Carbon::parse($dateTo)->endOfDay() : now()->endOfDay();
        $from = $dateFrom ? Carbon::parse($dateFrom)->startOfDay() : now()->subMonths(5)->startOfMonth();

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfMonth(), $from->copy()->endOfDay()];
        }

        $events = CollectionEvent::query()
            ->where('vendor_id', $vendor->id)
            ->whereDoesntHave('supersededBy')
            ->whereBetween('collected_at', [$from, $to])
            ->orderBy('collected_at')
            ->get([
                'id',
                'volume_liters',
                'volume_kg',
                'density_used',
                'field_ffa_percent',
                'field_miu_percent',
                'collected_at',
            ]);

        $density = CollectionEvent::UCO_DENSITY_KG_PER_LITER;
        $expectedMonthlyLiters = $this->expectedMonthlyLiters($vendor, $density);

        $buckets = $this->initializeBuckets($from, $to, $grouping);

        $totalLiters = 0.0;
        $totalKg = 0.0;
        $ffaWeightedSum = 0.0;
        $ffaLiters = 0.0;
        $miuWeightedSum = 0.0;
        $miuLiters = 0.0;

        foreach ($events as $ev) {
            $key = $this->bucketKey($ev->collected_at, $grouping);
            if (! isset($buckets[$key])) {
                continue;
            }

            $liters = (float) $ev->volume_liters;
            $kg = $ev->volume_kg !== null
                ? (float) $ev->volume_kg
                : round($liters * (float) ($ev->density_used ?: $density), 4);

            $buckets[$key]['liters'] += $liters;
            $buckets[$key]['kg'] += $kg;
            $buckets[$key]['collection_count']++;

            $totalLiters += $liters;
            $totalKg += $kg;

            if ($ev->field_ffa_percent !== null && $liters > 0) {
                $buckets[$key]['ffa_sum'] += $liters * (float) $ev->field_ffa_percent;
                $buckets[$key]['ffa_liters'] += $liters;
                $ffaWeightedSum += $liters * (float) $ev->field_ffa_percent;
                $ffaLiters += $liters;
            }

            if ($ev->field_miu_percent !== null && $liters > 0) {
                $buckets[$key]['miu_sum'] += $liters * (float) $ev->field_miu_percent;
                $buckets[$key]['miu_liters'] += $liters;
                $miuWeightedSum += $liters * (float) $ev->field_miu_percent;
                $miuLiters += $liters;
            }
        }

        // Lab results on vendor's collections (FR-E05: separate markers, never mixed into field averages).
        $labResults = LabResult::query()
            ->whereHas('collectionEvent', fn ($q) => $q->where('vendor_id', $vendor->id))
            ->whereDoesntHave('supersededBy')
            ->whereBetween('test_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('test_date')
            ->get(['id', 'collection_event_id', 'ffa_percent', 'miu_percent', 'test_date', 'test_source']);

        foreach ($labResults as $lab) {
            $key = $this->bucketKey(Carbon::parse($lab->test_date), $grouping);
            if (isset($buckets[$key])) {
                if ($lab->ffa_percent !== null) {
                    $buckets[$key]['lab_ffa'] = round((float) $lab->ffa_percent, 2);
                }
                if ($lab->miu_percent !== null) {
                    $buckets[$key]['lab_miu'] = round((float) $lab->miu_percent, 2);
                }
            }
        }

        $periods = [];
        foreach ($buckets as $b) {
            $liters = round($b['liters'], 2);
            $periods[] = [
                'key' => $b['key'],
                'label' => $b['label'],
                'liters' => $liters,
                'kg' => round($b['kg'], 2),
                'collection_count' => $b['collection_count'],
                'weighted_ffa' => $b['ffa_liters'] > 0 ? round($b['ffa_sum'] / $b['ffa_liters'], 2) : null,
                'weighted_miu' => $b['miu_liters'] > 0 ? round($b['miu_sum'] / $b['miu_liters'], 2) : null,
                'lab_ffa' => $b['lab_ffa'],
                'lab_miu' => $b['lab_miu'],
                'above_expected' => $grouping === 'month' && $expectedMonthlyLiters !== null && $liters > $expectedMonthlyLiters,
            ];
        }

        // Batch participation (FR-E07).
        $batches = BatchVendorSummary::query()
            ->with(['batch.latestStatusHistory', 'batch.latestEffectiveResult'])
            ->where('vendor_id', $vendor->id)
            ->orderByDesc('id')
            ->get()
            ->map(function (BatchVendorSummary $s) {
                $batch = $s->batch;

                return [
                    'batch_id' => $batch?->id,
                    'batch_code' => $batch?->batch_code ?? '-',
                    'created_at' => $batch?->created_at,
                    'liters' => (float) $s->liters,
                    'share_pct' => (float) $s->share_pct,
                    'status_label' => $batch?->currentStatusLabel() ?? '-',
                ];
            })
            ->all();

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'grouping' => $grouping,
            'expected_monthly_liters' => $expectedMonthlyLiters,
            'totals' => [
                'liters' => round($totalLiters, 2),
                'kg' => round($totalKg, 2),
                'collection_count' => $events->count(),
                'weighted_ffa' => $ffaLiters > 0 ? round($ffaWeightedSum / $ffaLiters, 2) : null,
                'weighted_miu' => $miuLiters > 0 ? round($miuWeightedSum / $miuLiters, 2) : null,
                'batch_count' => count($batches),
            ],
            'periods' => $periods,
            'batches' => $batches,
        ];
    }

    private function expectedMonthlyLiters(Vendor $vendor, float $density): ?float
    {
        if ($vendor->expected_monthly_volume === null || (float) $vendor->expected_monthly_volume <= 0) {
            return null;
        }

        $val = (float) $vendor->expected_monthly_volume;
        $unit = strtolower((string) ($vendor->expected_volume_unit ?? 'liters'));

        if ($unit === 'kg') {
            return round($val / ($density > 0 ? $density : 0.92), 2);
        }
        if ($unit === 'tonnes') {
            return round(($val * 1000.0) / ($density > 0 ? $density : 0.92), 2);
        }

        return round($val, 2);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function initializeBuckets(Carbon $from, Carbon $to, string $grouping): array
    {
        $buckets = [];
        $step = $grouping === 'week' ? '1 week' : '1 month';
        $cursor = $grouping === 'week' ? $from->copy()->startOfWeek() : $from->copy()->startOfMonth();

        foreach (CarbonPeriod::create($cursor, $step, $to) as $dt) {
            $key = $this->bucketKey($dt, $grouping);
            $buckets[$key] = [
                'key' => $key,
                'label' => $grouping === 'week' ? 'Wk ' . $dt->format('d M') : $dt->format('M Y'),
                'liters' => 0.0,
                'kg' => 0.0,
                'collection_count' => 0,
                'ffa_sum' => 0.0,
                'ffa_liters' => 0.0,
                'miu_sum' => 0.0,
                'miu_liters' => 0.0,
                'lab_ffa' => null,
                'lab_miu' => null,
            ];
        }

        return $buckets;
    }

    private function bucketKey(Carbon $dt, string $grouping): string
    {
        return $grouping === 'week' ? $dt->format('o-\\WW') : $dt->format('Y-m');
    }
}
