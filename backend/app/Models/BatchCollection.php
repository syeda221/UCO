<?php

namespace App\Models;

use App\Models\Concerns\IsAppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BatchCollection extends Model
{
    use IsAppendOnly;

    public $timestamps = false;

    protected $fillable = [
        'batch_id',
        'collection_event_id',
        'vendor_id',
        'vendor_code_snapshot',
        'vendor_name_snapshot',
        'vendor_tier_snapshot',
        'has_animal_origin_snapshot',
        'iscc_status_snapshot',
        'liters_allocated',
        'kg_allocated',
        'density_used',
        'weighbridge_kg',
        'field_ffa_percent',
        'field_miu_percent',
        'gps_mismatch_flag',
        'volume_above_expected_flag',
        'weighbridge_mismatch_flag',
        'disputed_acknowledged',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'has_animal_origin_snapshot' => 'boolean',
            'liters_allocated' => 'float',
            'kg_allocated' => 'float',
            'density_used' => 'float',
            'weighbridge_kg' => 'float',
            'field_ffa_percent' => 'float',
            'field_miu_percent' => 'float',
            'gps_mismatch_flag' => 'boolean',
            'volume_above_expected_flag' => 'boolean',
            'weighbridge_mismatch_flag' => 'boolean',
            'disputed_acknowledged' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    public function collectionEvent(): BelongsTo
    {
        return $this->belongsTo(CollectionEvent::class, 'collection_event_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }
}
