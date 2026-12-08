<?php

namespace App\Models;

use App\Models\Concerns\IsAppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BatchCorrectionLine extends Model
{
    use IsAppendOnly;

    public $timestamps = false;

    protected $fillable = [
        'batch_correction_id',
        'collection_event_id',
        'liters_delta',
        'kg_delta',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'liters_delta' => 'float',
            'kg_delta' => 'float',
            'created_at' => 'datetime',
        ];
    }

    public function correction(): BelongsTo
    {
        return $this->belongsTo(BatchCorrection::class, 'batch_correction_id');
    }

    public function collectionEvent(): BelongsTo
    {
        return $this->belongsTo(CollectionEvent::class, 'collection_event_id');
    }
}
