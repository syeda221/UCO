<?php

namespace App\Services;

/**
 * Single source of truth for Phase 2 batch totals, volume-weighted quality,
 * animal-origin flag inheritance, and Phase 1 risk flag summaries (FR-B01..B08).
 */
class BatchQualityCalculator
{
    /**
     * @param  array<int, array{
     *     collection_event_id: int,
     *     vendor_id: int,
     *     vendor_code: string,
     *     vendor_name: string,
     *     vendor_tier: string,
     *     has_animal_origin: bool,
     *     iscc_status: string,
     *     liters: float,
     *     kg: float,
     *     weighbridge_kg: float|null,
     *     field_ffa_percent: float|null,
     *     field_miu_percent: float|null,
     *     gps_mismatch_flag: bool,
     *     volume_above_expected_flag: bool,
     *     weighbridge_mismatch_flag: bool,
     * }>  $items
     * @return array<string, mixed>
     */
    public function calculate(array $items): array
    {
        $totalLiters = 0.0;
        $totalKg = 0.0;
        $ffaWeightedSum = 0.0;
        $ffaLiters = 0.0;
        $miuWeightedSum = 0.0;
        $miuLiters = 0.0;
        $missingReadingsLiters = 0.0;
        $missingFfaLiters = 0.0;
        $missingMiuLiters = 0.0;

        $hasAnimalOrigin = false;
        $animalOriginVendors = [];
        $gpsMismatchIds = [];
        $overVolumeIds = [];
        $weighbridgeMismatchIds = [];
        $isccIssueVendorIds = [];
        $weighbridgeTotalKg = 0.0;
        $weighbridgeCount = 0;

        $byVendor = [];

        foreach ($items as $item) {
            $liters = (float) $item['liters'];
            if ($liters <= 0) {
                continue;
            }
            $kg = (float) $item['kg'];
            $vid = (int) $item['vendor_id'];
            $cid = (int) $item['collection_event_id'];

            $totalLiters += $liters;
            $totalKg += $kg;

            $ffa = $item['field_ffa_percent'];
            $miu = $item['field_miu_percent'];

            if ($ffa !== null) {
                $ffaWeightedSum += $liters * (float) $ffa;
                $ffaLiters += $liters;
            } else {
                $missingFfaLiters += $liters;
            }

            if ($miu !== null) {
                $miuWeightedSum += $liters * (float) $miu;
                $miuLiters += $liters;
            } else {
                $missingMiuLiters += $liters;
            }

            if ($ffa === null && $miu === null) {
                $missingReadingsLiters += $liters;
            }

            if (! empty($item['has_animal_origin'])) {
                $hasAnimalOrigin = true;
                $animalOriginVendors[$vid] = [
                    'vendor_id' => $vid,
                    'vendor_code' => $item['vendor_code'],
                    'vendor_name' => $item['vendor_name'],
                ];
            }

            if (! empty($item['gps_mismatch_flag'])) {
                $gpsMismatchIds[] = $cid;
            }
            if (! empty($item['volume_above_expected_flag'])) {
                $overVolumeIds[] = $cid;
            }
            if (! empty($item['weighbridge_mismatch_flag'])) {
                $weighbridgeMismatchIds[] = $cid;
            }
            if (in_array((string) ($item['iscc_status'] ?? 'none'), ['none', 'expired'], true)) {
                $isccIssueVendorIds[$vid] = true;
            }
            if ($item['weighbridge_kg'] !== null) {
                $weighbridgeTotalKg += (float) $item['weighbridge_kg'];
                $weighbridgeCount++;
            }

            if (! isset($byVendor[$vid])) {
                $byVendor[$vid] = [
                    'vendor_id' => $vid,
                    'vendor_code' => $item['vendor_code'],
                    'vendor_name' => $item['vendor_name'],
                    'vendor_tier' => $item['vendor_tier'],
                    'has_animal_origin' => (bool) $item['has_animal_origin'],
                    'liters' => 0.0,
                    'kg' => 0.0,
                    'ffa_sum' => 0.0,
                    'ffa_liters' => 0.0,
                    'miu_sum' => 0.0,
                    'miu_liters' => 0.0,
                    'missing_liters' => 0.0,
                    'collection_count' => 0,
                ];
            }

            $byVendor[$vid]['liters'] += $liters;
            $byVendor[$vid]['kg'] += $kg;
            $byVendor[$vid]['collection_count']++;
            if ($ffa !== null) {
                $byVendor[$vid]['ffa_sum'] += $liters * (float) $ffa;
                $byVendor[$vid]['ffa_liters'] += $liters;
            }
            if ($miu !== null) {
                $byVendor[$vid]['miu_sum'] += $liters * (float) $miu;
                $byVendor[$vid]['miu_liters'] += $liters;
            }
            if ($ffa === null && $miu === null) {
                $byVendor[$vid]['missing_liters'] += $liters;
            }
        }

        $vendorSummaries = [];
        foreach ($byVendor as $v) {
            $vLiters = $v['liters'];
            $vendorSummaries[] = [
                'vendor_id' => $v['vendor_id'],
                'vendor_code_snapshot' => $v['vendor_code'],
                'vendor_name_snapshot' => $v['vendor_name'],
                'vendor_tier_snapshot' => $v['vendor_tier'],
                'has_animal_origin_snapshot' => $v['has_animal_origin'],
                'liters' => round($vLiters, 4),
                'kg' => round($v['kg'], 4),
                'share_pct' => $totalLiters > 0 ? round(($vLiters / $totalLiters) * 100, 4) : 0.0,
                'weighted_ffa' => $v['ffa_liters'] > 0 ? round($v['ffa_sum'] / $v['ffa_liters'], 4) : null,
                'weighted_miu' => $v['miu_liters'] > 0 ? round($v['miu_sum'] / $v['miu_liters'], 4) : null,
                'readings_missing_pct' => $vLiters > 0 ? round(($v['missing_liters'] / $vLiters) * 100, 2) : 0.0,
                'collection_count' => $v['collection_count'],
            ];
        }

        usort($vendorSummaries, fn ($a, $b) => $b['liters'] <=> $a['liters']);

        return [
            'total_liters' => round($totalLiters, 4),
            'total_kg' => round($totalKg, 4),
            'collection_count' => count($items),
            'vendor_count' => count($vendorSummaries),
            'has_animal_origin' => $hasAnimalOrigin,
            'animal_origin_vendors' => array_values($animalOriginVendors),
            'weighted_ffa' => $ffaLiters > 0 ? round($ffaWeightedSum / $ffaLiters, 4) : null,
            'weighted_miu' => $miuLiters > 0 ? round($miuWeightedSum / $miuLiters, 4) : null,
            'readings_missing_pct' => $totalLiters > 0 ? round(($missingReadingsLiters / $totalLiters) * 100, 2) : 0.0,
            'ffa_missing_pct' => $totalLiters > 0 ? round(($missingFfaLiters / $totalLiters) * 100, 2) : 0.0,
            'miu_missing_pct' => $totalLiters > 0 ? round(($missingMiuLiters / $totalLiters) * 100, 2) : 0.0,
            'vendor_summaries' => $vendorSummaries,
            'flags' => [
                'gps_mismatch_count' => count($gpsMismatchIds),
                'gps_mismatch_ids' => $gpsMismatchIds,
                'over_volume_count' => count($overVolumeIds),
                'over_volume_ids' => $overVolumeIds,
                'weighbridge_mismatch_count' => count($weighbridgeMismatchIds),
                'weighbridge_mismatch_ids' => $weighbridgeMismatchIds,
                'iscc_issue_vendor_count' => count($isccIssueVendorIds),
                'weighbridge_recorded_count' => $weighbridgeCount,
                'weighbridge_total_kg' => $weighbridgeCount > 0 ? round($weighbridgeTotalKg, 2) : null,
            ],
        ];
    }
}
