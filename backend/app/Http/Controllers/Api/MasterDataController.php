<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Container;
use App\Models\Vendor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MasterDataController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $collector = $request->user();
        $collector->update(['last_synced_at' => now()]);

        $collectorArea = trim((string) ($collector->assigned_area ?? ''));
        $hasDirectAssignments = Vendor::query()
            ->where('is_active', true)
            ->where('assigned_collector_id', $collector->id)
            ->exists();

        $vendorQuery = Vendor::query()->where('is_active', true);

        // Client rule (COL-004/005/006): assigned vendors per collector + any active vendor in collector's route area.
        // Never leak unrelated areas when a collector has neither an assigned area nor direct vendor assignments.
        if ($collectorArea !== '' || $hasDirectAssignments) {
            $vendorQuery->where(function ($q) use ($collector, $collectorArea) {
                $q->where('assigned_collector_id', $collector->id);
                if ($collectorArea !== '') {
                    $q->orWhereRaw("LOWER(TRIM(COALESCE(area_zone, ''))) = ?", [mb_strtolower($collectorArea)]);
                }
            });
        } else {
            $vendorQuery->whereRaw('1 = 0');
        }

        $vendors = $vendorQuery
            ->orderByRaw('CASE WHEN assigned_collector_id = ? THEN 0 ELSE 1 END', [$collector->id])
            ->orderBy('name')
            ->get([
                'id',
                'vendor_code',
                'name',
                'tier',
                'address',
                'area_zone',
                'assigned_collector_id',
                'gps_lat',
                'gps_lng',
                'mou_status',
                'mou_expiry_date',
                'qualiplast_tier',
                'expected_monthly_volume',
                'expected_volume_unit',
                'produces_10_plus_tonnes_monthly',
                'has_animal_origin',
                'iscc_declaration_status',
                'iscc_expiry_date',
                'contact_chain_json',
            ])->map(function (Vendor $v) {
                $primary = $v->primaryContact();
                $arr = $v->toArray();
                unset($arr['contact_chain_json']);
                $arr['primary_phone'] = $primary['phone'] ?? null;

                return $arr;
            });

        $containers = Container::query()
            ->where('status', 'active')
            ->orderBy('qr_code')
            ->get([
                'id',
                'qr_code',
                'qualiplast_tier',
                'capacity_liters',
                'assigned_vendor_id',
                'status',
                'custody_state',
            ]);

        return response()->json([
            'server_time' => now()->utc()->toIso8601String(),
            'settings' => [
                'density_kg_per_liter' => AppSetting::ucoDensity(),
                'gps_mismatch_threshold_meters' => AppSetting::gpsThresholdMeters(),
            ],
            'collector_profile' => [
                'id' => $collector->id,
                'name' => $collector->name,
                'collector_id_number' => $collector->collector_id_number,
                'assigned_area' => $collector->assigned_area,
                'vehicle_details' => $collector->vehicle_details,
            ],
            'vendors' => $vendors,
            'containers' => $containers,
        ]);
    }
}
