<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    public $timestamps = false;

    protected $fillable = ['key', 'value', 'label', 'updated_at'];

    protected function casts(): array
    {
        return [
            'updated_at' => 'datetime',
        ];
    }

    public static function getValue(string $key, ?string $default = null): ?string
    {
        try {
            $row = static::query()->where('key', $key)->first();

            return $row ? $row->value : $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    public static function setValue(string $key, string $value, ?string $label = null): void
    {
        $existing = static::query()->where('key', $key)->first();
        if ($existing) {
            $existing->update([
                'value' => $value,
                'label' => $label ?? $existing->label,
                'updated_at' => now(),
            ]);

            return;
        }

        static::create([
            'key' => $key,
            'value' => $value,
            'label' => $label,
            'updated_at' => now(),
        ]);
    }

    public static function ucoDensity(): float
    {
        $val = (float) static::getValue('uco_density_kg_per_liter', (string) CollectionEvent::UCO_DENSITY_KG_PER_LITER);

        return $val > 0 ? $val : CollectionEvent::UCO_DENSITY_KG_PER_LITER;
    }

    public static function gpsThresholdMeters(): float
    {
        $val = (float) static::getValue('gps_mismatch_threshold_meters', '200');

        return $val > 0 ? $val : 200.0;
    }
}
