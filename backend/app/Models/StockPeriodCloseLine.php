<?php

namespace App\Models;

use App\Models\Concerns\IsAppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockPeriodCloseLine extends Model
{
    use IsAppendOnly;

    public $timestamps = false;

    protected $fillable = [
        'period_close_id',
        'storage_location_id',
        'book_liters',
        'physical_liters',
        'variance_liters',
        'adjustment_entry_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'book_liters' => 'float',
            'physical_liters' => 'float',
            'variance_liters' => 'float',
            'created_at' => 'datetime',
        ];
    }

    public function periodClose(): BelongsTo
    {
        return $this->belongsTo(StockPeriodClose::class, 'period_close_id');
    }

    public function storageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class, 'storage_location_id');
    }
}
