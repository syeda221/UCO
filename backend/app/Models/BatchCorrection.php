<?php

namespace App\Models;

use App\Models\Concerns\IsAppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BatchCorrection extends Model
{
    use IsAppendOnly;

    public const TYPES = [
        'remove_collection',
        'change_liters',
        'change_storage_location',
        'source_reviewed',
        'other',
    ];

    public $timestamps = false;

    protected $fillable = [
        'batch_id',
        'type',
        'new_storage_location_id',
        'reason',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    public function newStorageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class, 'new_storage_location_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BatchCorrectionLine::class, 'batch_correction_id');
    }
}
