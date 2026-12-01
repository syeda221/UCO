<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\CollectionConfirmation;
use App\Models\CollectionEvent;
use App\Models\Container;
use App\Models\ContainerAssignment;
use App\Models\DailyTrip;
use App\Models\User;
use App\Models\Vendor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CollectionSyncService
{
    public function __construct(
        private readonly GpsService $gpsService,
        private readonly AuditService $auditService,
    ) {}

    /**
     * Idempotently store an offline-captured collection event.
     *
     * @return array{event: CollectionEvent, status: string}
     */
    public function syncEvent(User $collector, array $data, ?string $ipAddress = null): array
    {
        $existing = CollectionEvent::with(['photos', 'confirmation'])
            ->where('client_event_uuid', $data['client_event_uuid'])
            ->first();

        if ($existing) {
            return [
                'event' => $existing,
                'status' => 'already_synced',
            ];
        }

        $vendor = Vendor::find($data['vendor_id']);

        if (! $vendor) {
            throw ValidationException::withMessages([
                'vendor_id' => ['Selected vendor does not exist.'],
            ]);
        }

        $inactiveVendorFlag = ! (bool) $vendor->is_active;

        $container = null;
        if (! empty($data['container_id'])) {
            $container = Container::find($data['container_id']);
        } elseif (! empty($data['container_qr_code'])) {
            $container = Container::where('qr_code', trim($data['container_qr_code']))->first();
        }

        if (! $container) {
            throw ValidationException::withMessages([
                'container_id' => ['Container QR record could not be found.'],
            ]);
        }

        $scanMethod = $data['scan_method'] ?? 'qr_scan';
        $handlingMode = $data['handling_mode'] ?? 'swap';
        $fallbackReason = isset($data['fallback_reason']) ? trim((string) $data['fallback_reason']) : null;

        if ($scanMethod === 'manual_fallback' && empty($fallbackReason)) {
            throw ValidationException::withMessages([
                'fallback_reason' => ['A reason is required when using manual container fallback.'],
            ]);
        }

        if ($handlingMode === 'swap' && $container->custody_state === 'collected') {
            throw ValidationException::withMessages([
                'container_id' => ["Container {$container->qr_code} is already Collected (In Transit). Mark it At Depot before another Swap pickup."],
            ]);
        }

        $volumeLiters = round((float) $data['volume_liters'], 2);
        if ((float) $container->capacity_liters > 0 && $volumeLiters > (float) $container->capacity_liters) {
            throw ValidationException::withMessages([
                'volume_liters' => ["Volume ({$volumeLiters} L) cannot exceed container {$container->qr_code} capacity ({$container->capacity_liters} L)."],
            ]);
        }

        $containerMismatch = $container->assigned_vendor_id !== null
            && (int) $container->assigned_vendor_id !== (int) $vendor->id;
        $inactiveContainerFlag = $container->status !== 'active';

        $gpsEval = $this->gpsService->evaluateVendorProximity(
            $vendor,
            (float) $data['gps_lat'],
            (float) $data['gps_lng']
        );
        $gpsLowAccuracyFlag = isset($data['gps_accuracy_meters']) && (float) $data['gps_accuracy_meters'] > 100.0;

        $densityUsed = AppSetting::ucoDensity();
        $volumeKg = round($volumeLiters * $densityUsed, 2);

        $weighbridgeKg = isset($data['weighbridge_kg']) && $data['weighbridge_kg'] !== null && $data['weighbridge_kg'] !== ''
            ? round((float) $data['weighbridge_kg'], 2)
            : null;
        $weighbridgeMismatchFlag = $weighbridgeKg !== null && $volumeKg > 0
            && (abs($weighbridgeKg - $volumeKg) / $volumeKg) > 0.05;

        return DB::transaction(function () use (
            $collector,
            $vendor,
            $container,
            $data,
            $scanMethod,
            $handlingMode,
            $fallbackReason,
            $volumeLiters,
            $densityUsed,
            $volumeKg,
            $weighbridgeKg,
            $weighbridgeMismatchFlag,
            $containerMismatch,
            $inactiveContainerFlag,
            $inactiveVendorFlag,
            $gpsEval,
            $gpsLowAccuracyFlag,
            $ipAddress
        ) {
            $now = now();
            $collectedAt = Carbon::parse($data['collected_at'])->utc();

            $volumeAboveExpected = false;
            if ($vendor->expected_monthly_volume !== null && (float) $vendor->expected_monthly_volume > 0) {
                $expectedLiters = $vendor->expected_volume_unit === 'kg'
                    ? ((float) $vendor->expected_monthly_volume / $densityUsed)
                    : (float) $vendor->expected_monthly_volume;

                $monthCollected = (float) CollectionEvent::query()
                    ->where('vendor_id', $vendor->id)
                    ->whereBetween('collected_at', [
                        $collectedAt->copy()->startOfMonth()->utc(),
                        $collectedAt->copy()->endOfMonth()->utc(),
                    ])
                    ->whereDoesntHave('supersededBy')
                    ->sum('volume_liters');

                $volumeAboveExpected = ($monthCollected + $volumeLiters) > $expectedLiters;
            }

            $dailyTrip = DailyTrip::findOrCreateForDate(
                collectorId: $collector->id,
                tripDate: $collectedAt->toDateString(),
                defaults: [
                    'total_distance_km' => (float) ($data['trip_distance_km'] ?? 0),
                    'fuel_trip_cost' => (float) ($data['fuel_trip_cost'] ?? 0),
                    'collector_pay' => (float) ($data['collector_pay'] ?? 0),
                ]
            );

            $event = CollectionEvent::create([
                'client_event_uuid' => $data['client_event_uuid'],
                'vendor_id' => $vendor->id,
                'collector_id' => $collector->id,
                'daily_trip_id' => $dailyTrip->id,
                'container_id' => $container->id,
                'scan_method' => $scanMethod,
                'handling_mode' => $handlingMode,
                'fallback_reason' => $fallbackReason,
                'container_mismatch_flag' => $containerMismatch,
                'container_overload_flag' => false,
                'inactive_container_flag' => $inactiveContainerFlag,
                'inactive_vendor_flag' => $inactiveVendorFlag,
                'volume_above_expected_flag' => $volumeAboveExpected,
                'collected_at' => $collectedAt,
                'synced_at' => $now,
                'gps_lat' => $data['gps_lat'],
                'gps_lng' => $data['gps_lng'],
                'gps_accuracy_meters' => $data['gps_accuracy_meters'] ?? null,
                'gps_is_mocked' => (bool) ($data['gps_is_mocked'] ?? false),
                'gps_distance_meters' => $gpsEval['distance_meters'],
                'gps_mismatch_flag' => $gpsEval['is_mismatch'],
                'gps_low_accuracy_flag' => $gpsLowAccuracyFlag,
                'volume_liters' => $volumeLiters,
                'volume_kg' => $volumeKg,
                'density_used' => $densityUsed,
                'weighbridge_kg' => $weighbridgeKg,
                'weighbridge_mismatch_flag' => $weighbridgeMismatchFlag,
                'field_ffa_percent' => $data['field_ffa_percent'] ?? null,
                'field_miu_percent' => $data['field_miu_percent'] ?? null,
                'field_device_type' => $data['field_device_type'],
                'payment_amount' => $data['payment_amount'] ?? 0,
                'payment_method' => $data['payment_method'] ?? 'cash',
                'payment_reference' => $data['payment_reference'] ?? null,
                'collector_pay' => $data['collector_pay'] ?? null,
                'fuel_trip_cost' => $data['fuel_trip_cost'] ?? null,
                'trip_distance_km' => $data['trip_distance_km'] ?? null,
                'receipt_channel' => $data['receipt_channel'] ?? null,
                'receipt_sent_at' => ! empty($data['receipt_sent_at'])
                    ? Carbon::parse($data['receipt_sent_at'])->utc()
                    : null,
                'created_at' => $now,
            ]);

            $primaryContact = $vendor->primaryContact();
            CollectionConfirmation::create([
                'collection_event_id' => $event->id,
                'token' => bin2hex(random_bytes(32)),
                'status' => 'pending',
                'channel' => $data['receipt_channel'] ?? 'whatsapp',
                'recipient_phone' => $primaryContact['phone'] ?? null,
                'expires_at' => $now->copy()->addDays(7),
            ]);

            $containerUpdates = ['last_scanned_at' => $collectedAt];
            if ($handlingMode === 'swap' && $container->status === 'active') {
                $containerUpdates['custody_state'] = 'collected';
                ContainerAssignment::create([
                    'container_id' => $container->id,
                    'from_vendor_id' => $container->assigned_vendor_id,
                    'to_vendor_id' => $container->assigned_vendor_id,
                    'assigned_by_user_id' => $collector->id,
                    'action' => 'collected_swap',
                    'notes' => "Picked up via Event #{$event->id}",
                    'created_at' => $now,
                ]);
            }
            $container->update($containerUpdates);

            $collector->update(['last_synced_at' => $now]);

            $this->auditService->log(
                actorUserId: $collector->id,
                action: 'collection_synced',
                entityType: 'collection_event',
                entityId: $event->id,
                metadata: [
                    'client_event_uuid' => $event->client_event_uuid,
                    'vendor_code' => $vendor->vendor_code,
                    'container_qr' => $container->qr_code,
                    'scan_method' => $scanMethod,
                    'handling_mode' => $handlingMode,
                    'density_used' => $densityUsed,
                    'volume_kg' => $volumeKg,
                    'weighbridge_kg' => $weighbridgeKg,
                    'weighbridge_mismatch_flag' => $weighbridgeMismatchFlag,
                    'gps_distance_meters' => $gpsEval['distance_meters'],
                    'gps_mismatch_flag' => $gpsEval['is_mismatch'],
                    'gps_low_accuracy_flag' => $gpsLowAccuracyFlag,
                    'container_mismatch_flag' => $containerMismatch,
                    'inactive_container_flag' => $inactiveContainerFlag,
                    'inactive_vendor_flag' => $inactiveVendorFlag,
                    'volume_above_expected_flag' => $volumeAboveExpected,
                ],
                ipAddress: $ipAddress
            );

            return [
                'event' => $event->load(['photos', 'confirmation']),
                'status' => 'created',
            ];
        });
    }
}
