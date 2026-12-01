<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyTrip extends Model
{
    protected $fillable = [
        'collector_id',
        'trip_date',
        'total_distance_km',
        'fuel_trip_cost',
        'collector_pay',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'trip_date' => 'date:Y-m-d',
            'total_distance_km' => 'float',
            'fuel_trip_cost' => 'float',
            'collector_pay' => 'float',
        ];
    }

    public function setTripDateAttribute($value): void
    {
        $this->attributes['trip_date'] = Carbon::parse($value)->toDateString();
    }

    public static function findOrCreateForDate(int $collectorId, string $tripDate, array $defaults = []): self
    {
        $normalizedDate = Carbon::parse($tripDate)->toDateString();
        $existing = static::query()
            ->where('collector_id', $collectorId)
            ->whereDate('trip_date', $normalizedDate)
            ->first();

        if ($existing) {
            return $existing;
        }

        return static::create(array_merge([
            'collector_id' => $collectorId,
            'trip_date' => $normalizedDate,
            'total_distance_km' => 0,
            'fuel_trip_cost' => 0,
            'collector_pay' => 0,
        ], $defaults));
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collector_id');
    }

    public function collectionEvents(): HasMany
    {
        return $this->hasMany(CollectionEvent::class, 'daily_trip_id');
    }

    /**
     * Allocates this trip's total fuel & collector pay proportionally by each event's share of total effective liters.
     *
     * @return array{total_liters: float, share_ratio: float, allocated_fuel: float, allocated_pay: float, allocated_distance_km: float}
     */
    public function allocateForEvent(CollectionEvent $event): array
    {
        $totalLiters = (float) $this->collectionEvents()
            ->whereDoesntHave('supersededBy')
            ->sum('volume_liters');

        if ($totalLiters <= 0) {
            return [
                'total_liters' => 0.0,
                'share_ratio' => 0.0,
                'allocated_fuel' => 0.0,
                'allocated_pay' => 0.0,
                'allocated_distance_km' => 0.0,
            ];
        }

        $ratio = (float) $event->volume_liters / $totalLiters;

        return [
            'total_liters' => round($totalLiters, 2),
            'share_ratio' => round($ratio, 4),
            'allocated_fuel' => round((float) $this->fuel_trip_cost * $ratio, 2),
            'allocated_pay' => round((float) $this->collector_pay * $ratio, 2),
            'allocated_distance_km' => round((float) $this->total_distance_km * $ratio, 2),
        ];
    }
}
