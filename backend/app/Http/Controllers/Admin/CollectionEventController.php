<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\CollectionEvent;
use App\Models\CollectionPhoto;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AuditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CollectionEventController extends Controller
{
    public function __construct(private readonly AuditService $auditService) {}

    public function index(Request $request): View
    {
        $query = $this->buildFilteredQuery($request);

        $effectiveBase = (clone $query)->reorder()->whereDoesntHave('supersededBy');
        $effectiveLiters = (float) (clone $effectiveBase)->sum('volume_liters');
        $effectiveKg = (float) (clone $effectiveBase)
            ->selectRaw('COALESCE(SUM(COALESCE(volume_kg, volume_liters * density_used)), 0) as total_kg')
            ->value('total_kg');

        $summary = [
            'effective_count' => (clone $effectiveBase)->count(),
            'total_liters' => $effectiveLiters,
            'total_kg' => round($effectiveKg, 1),
            'total_payout' => (float) (clone $effectiveBase)->sum('payment_amount'),
            'flagged_count' => (clone $effectiveBase)->where(function ($q) {
                $q->where('gps_mismatch_flag', true)
                    ->orWhere('gps_low_accuracy_flag', true)
                    ->orWhere('scan_method', 'manual_fallback')
                    ->orWhere('container_mismatch_flag', true)
                    ->orWhere('container_overload_flag', true)
                    ->orWhere('inactive_container_flag', true)
                    ->orWhere('inactive_vendor_flag', true)
                    ->orWhere('volume_above_expected_flag', true)
                    ->orWhere('weighbridge_mismatch_flag', true)
                    ->orWhere('gps_is_mocked', true)
                    ->orWhereHas('confirmation', fn ($cq) => $cq->where('status', 'disputed'));
            })->count(),
        ];

        $events = $query->paginate(20)->withQueryString();

        $vendors = Vendor::orderBy('name')->get(['id', 'vendor_code', 'name']);
        $collectors = User::where('role', User::ROLE_COLLECTOR)->orderBy('name')->get(['id', 'name']);

        return view('admin.events.index', compact('events', 'vendors', 'collectors', 'summary'));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $query = $this->buildFilteredQuery($request);
        $filename = 'uco-collection-events-' . now()->format('Ymd-His') . '.csv';

        $this->auditService->log(
            actorUserId: $request->user()->id,
            action: 'events_exported_csv',
            entityType: 'collection_event',
            metadata: ['filters' => $request->except(['page'])],
            ipAddress: $request->ip()
        );

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Event ID',
                'Client UUID',
                'Record Status',
                'Collected At (UTC)',
                'Synced At (UTC)',
                'Vendor Code',
                'Vendor Name',
                'Collector',
                'Container QR',
                'Handling Mode',
                'Volume (L)',
                'Density Used (kg/L)',
                'Calculated Weight (kg)',
                'Weighbridge (kg)',
                'Field FFA (%)',
                'Field MIU (%)',
                'Device',
                'Payment Amount',
                'Payment Method',
                'Confirmation Status',
                'Flags',
            ]);

            $query->chunk(200, function ($events) use ($handle) {
                foreach ($events as $evt) {
                    $flags = array_filter([
                        $evt->gps_mismatch_flag ? 'GPS Mismatch' : null,
                        $evt->gps_low_accuracy_flag ? 'Low GPS Accuracy' : null,
                        $evt->gps_is_mocked ? 'Mock GPS' : null,
                        $evt->scan_method === 'manual_fallback' ? 'Manual QR Fallback' : null,
                        $evt->container_mismatch_flag ? 'Container Mismatch' : null,
                        $evt->container_overload_flag ? 'Over Capacity' : null,
                        $evt->inactive_container_flag ? 'Damaged/Retired QR' : null,
                        $evt->inactive_vendor_flag ? 'Inactive Vendor' : null,
                        $evt->volume_above_expected_flag ? 'Above Expected Vol' : null,
                        $evt->weighbridge_mismatch_flag ? 'Weighbridge Mismatch' : null,
                    ]);

                    fputcsv($handle, [
                        $evt->id,
                        $evt->client_event_uuid,
                        $evt->supersededBy ? 'Superseded' : ($evt->supersedes_event_id ? 'Correction' : 'Original'),
                        $evt->collected_at?->toIso8601String(),
                        $evt->synced_at?->toIso8601String(),
                        $evt->vendor?->vendor_code,
                        $evt->vendor?->name,
                        $evt->collector?->name,
                        $evt->container?->qr_code,
                        strtoupper($evt->handling_mode ?? 'swap'),
                        $evt->volume_liters,
                        $evt->density_used ?? CollectionEvent::UCO_DENSITY_KG_PER_LITER,
                        $evt->computedKg(),
                        $evt->weighbridge_kg,
                        $evt->field_ffa_percent,
                        $evt->field_miu_percent,
                        $evt->field_device_type,
                        $evt->payment_amount,
                        $evt->payment_method,
                        $evt->confirmation?->status ?? 'none',
                        implode('; ', $flags) ?: 'Clean',
                    ]);
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildFilteredQuery(Request $request): Builder
    {
        $query = CollectionEvent::with([
            'vendor:id,vendor_code,name,tier,gps_lat,gps_lng',
            'collector:id,name,assigned_area',
            'container:id,qr_code,qualiplast_tier',
            'photos:id,collection_event_id,photo_type,sha256_hash',
            'supersededBy:id,supersedes_event_id',
            'confirmation:id,collection_event_id,status,token',
        ]);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('client_event_uuid', 'like', "%{$search}%")
                    ->orWhereHas('vendor', fn ($vq) => $vq->where('name', 'like', "%{$search}%")->orWhere('vendor_code', 'like', "%{$search}%"))
                    ->orWhereHas('collector', fn ($uq) => $uq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('container', fn ($cq) => $cq->where('qr_code', 'like', "%{$search}%"));
                if (ctype_digit(ltrim($search, '#'))) {
                    $q->orWhere('id', (int) ltrim($search, '#'));
                }
            });
        }

        if ($vendorId = $request->input('vendor_id')) {
            $query->where('vendor_id', $vendorId);
        }

        if ($collectorId = $request->input('collector_id')) {
            $query->where('collector_id', $collectorId);
        }

        if ($device = $request->input('device')) {
            $query->where('field_device_type', $device);
        }

        if ($flag = $request->input('flag')) {
            match ($flag) {
                'gps_mismatch' => $query->where('gps_mismatch_flag', true),
                'gps_low_accuracy' => $query->where('gps_low_accuracy_flag', true),
                'manual_fallback' => $query->where('scan_method', 'manual_fallback'),
                'container_mismatch' => $query->where('container_mismatch_flag', true),
                'container_overload' => $query->where('container_overload_flag', true),
                'inactive_container' => $query->where('inactive_container_flag', true),
                'inactive_vendor' => $query->where('inactive_vendor_flag', true),
                'above_expected' => $query->where('volume_above_expected_flag', true),
                'weighbridge_mismatch' => $query->where('weighbridge_mismatch_flag', true),
                'mock_gps' => $query->where('gps_is_mocked', true),
                'disputed' => $query->whereHas('confirmation', fn ($cq) => $cq->where('status', 'disputed')),
                'confirmed' => $query->whereHas('confirmation', fn ($cq) => $cq->where('status', 'confirmed')),
                'pending_confirm' => $query->whereHas('confirmation', fn ($cq) => $cq->where('status', 'pending')),
                default => null,
            };
        }

        if ($dateFrom = $request->input('date_from')) {
            $query->whereDate('collected_at', '>=', $dateFrom);
        }

        if ($dateTo = $request->input('date_to')) {
            $query->whereDate('collected_at', '<=', $dateTo);
        }

        $sort = $request->input('sort');
        $dir = strtolower((string) $request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        match ($sort) {
            'volume_liters' => $query->orderBy('volume_liters', $dir)->orderByDesc('id'),
            default => $query->orderBy('collected_at', $dir)->orderByDesc('id'),
        };

        return $query;
    }

    public function show(CollectionEvent $event): View
    {
        $event->load([
            'vendor',
            'collector',
            'dailyTrip',
            'container',
            'photos',
            'confirmation',
            'supersedesEvent',
            'supersededBy',
            'createdByAdmin',
            'batchAllocations.batch.latestEffectiveResult.storageLocation',
            'batchAllocations.batch.corrections.lines',
        ]);

        $tripAllocation = $event->dailyTrip?->allocateForEvent($event);

        $receiptLogs = AuditLog::with('actor:id,name')
            ->where('entity_type', 'collection_event')
            ->where('entity_id', $event->id)
            ->where('action', 'vendor_receipt_dispatched')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return view('admin.events.show', compact('event', 'receiptLogs', 'tripAllocation'));
    }

    public function logCorrection(Request $request, CollectionEvent $event): RedirectResponse
    {
        if ($event->supersededBy()->exists()) {
            return back()->withErrors([
                'correction_reason' => 'This record has already been superseded by a newer correction.',
            ]);
        }

        $validated = $request->validate([
            'volume_liters' => ['required', 'numeric', 'gt:0', 'max:50000'],
            'field_ffa_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'field_miu_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'payment_method' => ['required', Rule::in(CollectionEvent::PAYMENT_METHODS)],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'collector_pay' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'fuel_trip_cost' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'trip_distance_km' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'correction_reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $newEvent = DB::transaction(function () use ($event, $validated, $request) {
            $now = now();
            $volumeLiters = round((float) $validated['volume_liters'], 2);
            $density = ($event->density_used !== null && $event->density_used > 0)
                ? (float) $event->density_used
                : AppSetting::ucoDensity();
            $volumeKg = round($volumeLiters * $density, 2);
            $containerCap = (float) ($event->container?->capacity_liters ?? 0);
            $containerOverloadFlag = $containerCap > 0 && $volumeLiters > $containerCap;
            $weighbridgeKg = $event->weighbridge_kg;
            $weighbridgeMismatchFlag = $weighbridgeKg !== null && $volumeKg > 0
                && (abs($weighbridgeKg - $volumeKg) / $volumeKg) > 0.05;

            $replacement = CollectionEvent::create([
                'client_event_uuid' => (string) Str::uuid(),
                'vendor_id' => $event->vendor_id,
                'collector_id' => $event->collector_id,
                'daily_trip_id' => $event->daily_trip_id,
                'container_id' => $event->container_id,
                'scan_method' => $event->scan_method,
                'handling_mode' => $event->handling_mode ?? 'swap',
                'fallback_reason' => $event->fallback_reason,
                'container_mismatch_flag' => $event->container_mismatch_flag,
                'container_overload_flag' => $containerOverloadFlag,
                'inactive_container_flag' => $event->inactive_container_flag,
                'inactive_vendor_flag' => $event->inactive_vendor_flag,
                'volume_above_expected_flag' => $event->volume_above_expected_flag,
                'collected_at' => $event->collected_at,
                'synced_at' => $now,
                'gps_lat' => $event->gps_lat,
                'gps_lng' => $event->gps_lng,
                'gps_accuracy_meters' => $event->gps_accuracy_meters,
                'gps_is_mocked' => $event->gps_is_mocked,
                'gps_distance_meters' => $event->gps_distance_meters,
                'gps_mismatch_flag' => $event->gps_mismatch_flag,
                'gps_low_accuracy_flag' => $event->gps_low_accuracy_flag,
                'volume_liters' => $volumeLiters,
                'volume_kg' => $volumeKg,
                'density_used' => $density,
                'weighbridge_kg' => $weighbridgeKg,
                'weighbridge_mismatch_flag' => $weighbridgeMismatchFlag,
                'field_ffa_percent' => $validated['field_ffa_percent'] ?? null,
                'field_miu_percent' => $validated['field_miu_percent'] ?? null,
                'field_device_type' => $event->field_device_type,
                'payment_amount' => $validated['payment_amount'],
                'payment_method' => $validated['payment_method'],
                'payment_reference' => $validated['payment_reference'] ?? null,
                'collector_pay' => $validated['collector_pay'] ?? $event->collector_pay,
                'fuel_trip_cost' => $validated['fuel_trip_cost'] ?? $event->fuel_trip_cost,
                'trip_distance_km' => $validated['trip_distance_km'] ?? $event->trip_distance_km,
                'receipt_channel' => $event->receipt_channel,
                'receipt_sent_at' => $event->receipt_sent_at,
                'supersedes_event_id' => $event->id,
                'correction_reason' => $validated['correction_reason'],
                'created_by_admin_id' => $request->user()->id,
                'created_at' => $now,
            ]);

            $this->auditService->log(
                actorUserId: $request->user()->id,
                action: 'collection_corrected',
                entityType: 'collection_event',
                entityId: $replacement->id,
                metadata: [
                    'supersedes_event_id' => $event->id,
                    'reason' => $validated['correction_reason'],
                    'old_volume' => $event->volume_liters,
                    'new_volume' => $replacement->volume_liters,
                ],
                ipAddress: $request->ip()
            );

            return $replacement;
        });

        return redirect()->route('admin.events.show', $newEvent)
            ->with('success', "Append-only correction record #{$newEvent->id} created (original #{$event->id} preserved).");
    }

    public function showPhoto(CollectionPhoto $photo): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($photo->file_path), 404);

        return Storage::disk('local')->response($photo->file_path);
    }

    public function setVendorGps(Request $request, CollectionEvent $event): RedirectResponse
    {
        $vendor = $event->vendor;
        abort_unless($vendor !== null, 404);

        $oldLat = $vendor->gps_lat;
        $oldLng = $vendor->gps_lng;

        $vendor->update([
            'gps_lat' => $event->gps_lat,
            'gps_lng' => $event->gps_lng,
        ]);

        $this->auditService->log(
            actorUserId: $request->user()->id,
            action: 'vendor_gps_updated_from_pickup',
            entityType: 'vendor',
            entityId: $vendor->id,
            metadata: [
                'from_event_id' => $event->id,
                'old_lat' => $oldLat,
                'old_lng' => $oldLng,
                'new_lat' => $event->gps_lat,
                'new_lng' => $event->gps_lng,
            ],
            ipAddress: $request->ip()
        );

        return back()->with('success', "Vendor {$vendor->vendor_code} GPS updated to pickup coordinates ({$event->gps_lat}, {$event->gps_lng}).");
    }

    public function logReceiptDispatched(Request $request, CollectionEvent $event)
    {
        $channel = trim((string) $request->input('channel', 'whatsapp')) ?: 'whatsapp';

        $this->auditService->log(
            actorUserId: $request->user()->id,
            action: 'vendor_receipt_dispatched',
            entityType: 'collection_event',
            entityId: $event->id,
            metadata: [
                'channel' => $channel,
                'vendor_code' => $event->vendor?->vendor_code,
            ],
            ipAddress: $request->ip()
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'timestamp' => now()->format('d M Y, H:i')]);
        }

        return back()->with('success', 'Vendor receipt dispatch logged in audit trail.');
    }
}
