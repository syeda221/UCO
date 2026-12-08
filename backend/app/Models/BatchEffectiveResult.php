<?php

namespace App\Models;

use App\Models\Concerns\IsAppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BatchEffectiveResult extends Model
{
    use IsAppendOnly;

    public $timestamps = false;

    protected $fillable = [
        'batch_id',
        'batch_correction_id',
        'storage_location_id',
        'total_liters',
        'total_kg',
        'collection_count',
        'vendor_count',
        'has_animal_origin',
        'weighted_ffa',
        'weighted_miu',
        'readings_missing_pct',
        'effective_vendor_summaries_json',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'total_liters' => 'float',
            'total_kg' => 'float',
            'collection_count' => 'integer',
            'vendor_count' => 'integer',
            'has_animal_origin' => 'boolean',
            'weighted_ffa' => 'float',
            'weighted_miu' => 'float',
            'readings_missing_pct' => 'float',
            'effective_vendor_summaries_json' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    public function correction(): BelongsTo
    {
        return $this->belongsTo(BatchCorrection::class, 'batch_correction_id');
    }

    public function storageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class, 'storage_location_id');
    }
}
