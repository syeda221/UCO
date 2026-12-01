<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CollectionEvent;
use App\Models\DailyTrip;
use App\Services\AuditService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TripController extends Controller
{
    public function today(Request $request): JsonResponse
    {
        $collector = $request->user();
        $dateInput = $request->query('date');
        $tripDate = $dateInput
            ? Carbon::parse((string) $dateInput)->toDateString()
            : now('UTC')->toDateString();

        $trip = DailyTrip::query()
            ->where('collector_id', $collector->id)
            ->whereDate('trip_date', $tripDate)
            ->first();

        $dayEvents = CollectionEvent::query()
            ->where('collector_id', $collector->id)
            ->whereDate('collected_at', $tripDate)
            ->whereDoesntHave('supersededBy');

        $pickupsCount = (clone $dayEvents)->count();
        $totalLiters = (float) (clone $dayEvents)->sum('volume_liters');

        return response()->json([
            'trip' => [
                'id' => $trip?->id,
                'trip_date' => $tripDate,
                'total_distance_km' => (float) ($trip?->total_distance_km ?? 0),
                'fuel_trip_cost' => (float) ($trip?->fuel_trip_cost ?? 0),
                'collector_pay' => (float) ($trip?->collector_pay ?? 0),
                'notes' => $trip?->notes,
                'pickups_count' => $pickupsCount,
                'total_liters' => round($totalLiters, 2),
            ],
        ]);
    }

    public function sync(Request $request, AuditService $audit): JsonResponse
    {
        foreach (['total_distance_km', 'fuel_trip_cost', 'collector_pay'] as $field) {
            if ($request->filled($field)) {
                $request->merge([$field => str_replace(',', '.', (string) $request->input($field))]);
            }
        }

        $validated = $request->validate([
            'trip_date' => ['nullable', 'date'],
            'total_distance_km' => ['required', 'numeric', 'min:0', 'max:10000'],
            'fuel_trip_cost' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'collector_pay' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $collector = $request->user();
        $tripDate = ! empty($validated['trip_date'])
            ? Carbon::parse((string) $validated['trip_date'])->toDateString()
            : now('UTC')->toDateString();

        $trip = DailyTrip::findOrCreateForDate($collector->id, $tripDate);
        $trip->update([
            'total_distance_km' => round((float) $validated['total_distance_km'], 2),
            'fuel_trip_cost' => round((float) $validated['fuel_trip_cost'], 2),
            'collector_pay' => round((float) $validated['collector_pay'], 2),
            'notes' => isset($validated['notes']) ? trim((string) $validated['notes']) ?: null : null,
        ]);

        $audit->log(
            actorUserId: $collector->id,
            action: 'daily_trip_synced',
            entityType: 'daily_trip',
            entityId: $trip->id,
            metadata: [
                'trip_date' => $tripDate,
                'total_distance_km' => $trip->total_distance_km,
                'fuel_trip_cost' => $trip->fuel_trip_cost,
                'collector_pay' => $trip->collector_pay,
            ],
            ipAddress: $request->ip()
        );

        return response()->json([
            'status' => 'synced',
            'trip' => [
                'id' => $trip->id,
                'trip_date' => $trip->trip_date->toDateString(),
                'total_distance_km' => $trip->total_distance_km,
                'fuel_trip_cost' => $trip->fuel_trip_cost,
                'collector_pay' => $trip->collector_pay,
                'notes' => $trip->notes,
            ],
        ]);
    }
}
