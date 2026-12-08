<?php

namespace App\Models;

use App\Models\Concerns\IsAppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BatchVendorSummary extends Model
{
    use IsAppendOnly;

    public $timestamps = false;

    protected $fillable = [
        'batch_id',
        'vendor_id',
        'vendor_code_snapshot',
        'vendor_name_snapshot',
        'vendor_tier_snapshot',
        'has_animal_origin_snapshot',
        'liters',
        'kg',
        'share_pct',
        'weighted_ffa',
        'weighted_miu',
        'readings_missing_pct',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'has_animal_origin_snapshot' => 'boolean',
            'liters' => 'float',
            'kg' => 'float',
            'share_pct' => 'float',
            'weighted_ffa' => 'float',
            'weighted_miu' => 'float',
            'readings_missing_pct' => 'float',
            'created_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }
}
