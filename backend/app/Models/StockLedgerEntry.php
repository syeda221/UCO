<?php

namespace App\Models;

use App\Models\Concerns\IsAppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StockLedgerEntry extends Model
{
    use IsAppendOnly;

    public const TYPES = ['in', 'loss', 'shipped_out', 'adjustment', 'reversal'];

    public const LOSS_CATEGORIES = [
        'spillage' => 'Spillage',
        'handling_loss' => 'Handling Loss',
        'sediment_water_removed' => 'Sediment / Water Removed',
        'sampling' => 'Sampling',
        'other' => 'Other',
    ];

    public $timestamps = false;

    protected $fillable = [
        'batch_id',
        'storage_location_id',
        'type',
        'liters',
        'kg',
        'entry_date',
        'recorded_at',
        'category',
        'reason',
        'reverses_entry_id',
        'period_close_id',
        'source',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'liters' => 'float',
            'kg' => 'float',
            'entry_date' => 'date',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    public function storageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class, 'storage_location_id');
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_entry_id');
    }

    public function reversedBy(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_entry_id');
    }

    public function periodClose(): BelongsTo
    {
        return $this->belongsTo(StockPeriodClose::class, 'period_close_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
