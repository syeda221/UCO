<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DailyTrip;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DailyTripController extends Controller
{
    public function index(Request $request): View
    {
        $query = DailyTrip::query()
            ->with('collector:id,name,assigned_area,vehicle_details')
            ->withCount(['collectionEvents as effective_events_count' => fn ($q) => $q->whereDoesntHave('supersededBy')])
            ->withSum(['collectionEvents as total_liters' => fn ($q) => $q->whereDoesntHave('supersededBy')], 'volume_liters');

        if ($collectorId = $request->input('collector_id')) {
            $query->where('collector_id', $collectorId);
        }

        if ($dateFrom = $request->input('date_from')) {
            $query->whereDate('trip_date', '>=', $dateFrom);
        }

        if ($dateTo = $request->input('date_to')) {
            $query->whereDate('trip_date', '<=', $dateTo);
        }

        $trips = $query->orderByDesc('trip_date')->orderByDesc('id')->paginate(20)->withQueryString();
        $collectors = User::where('role', User::ROLE_COLLECTOR)->orderBy('name')->get(['id', 'name']);

        $summary = [
            'trips_count' => DailyTrip::count(),
            'total_distance' => (float) DailyTrip::sum('total_distance_km'),
            'total_fuel' => (float) DailyTrip::sum('fuel_trip_cost'),
            'total_pay' => (float) DailyTrip::sum('collector_pay'),
        ];

        return view('admin.trips.index', compact('trips', 'collectors', 'summary'));
    }

    public function update(Request $request, DailyTrip $trip, AuditService $audit): RedirectResponse
    {
        foreach (['total_distance_km', 'fuel_trip_cost', 'collector_pay'] as $field) {
            if ($request->filled($field)) {
                $request->merge([$field => str_replace(',', '.', (string) $request->input($field))]);
            }
        }

        $validated = $request->validate([
            'total_distance_km' => ['required', 'numeric', 'min:0', 'max:10000'],
            'fuel_trip_cost' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'collector_pay' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $before = $trip->only(['total_distance_km', 'fuel_trip_cost', 'collector_pay', 'notes']);

        $trip->update([
            'total_distance_km' => round((float) $validated['total_distance_km'], 2),
            'fuel_trip_cost' => round((float) $validated['fuel_trip_cost'], 2),
            'collector_pay' => round((float) $validated['collector_pay'], 2),
            'notes' => isset($validated['notes']) ? trim((string) $validated['notes']) ?: null : null,
        ]);

        $changes = $audit->computeDiff($before, $trip->fresh()->only(array_keys($before)));

        if (! empty($changes)) {
            $audit->log(
                actorUserId: $request->user()->id,
                action: 'daily_trip_updated',
                entityType: 'daily_trip',
                entityId: $trip->id,
                metadata: [
                    'trip_date' => $trip->trip_date?->toDateString(),
                    'collector_id' => $trip->collector_id,
                    'changes' => $changes,
                ],
                ipAddress: $request->ip()
            );
        }

        return back()->with('success', 'Daily trip costs updated and proportional allocation refreshed.');
    }
}
