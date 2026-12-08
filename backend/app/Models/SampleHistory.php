<?php

namespace App\Models;

use App\Models\Concerns\IsAppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SampleHistory extends Model
{
    use IsAppendOnly;

    public const EVENTS = ['created', 'moved', 'used_up', 'correction'];

    public $timestamps = false;

    protected $table = 'sample_history';

    protected $fillable = [
        'retained_sample_id',
        'event',
        'storage_location_id',
        'corrected_sample_id',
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

    public function retainedSample(): BelongsTo
    {
        return $this->belongsTo(RetainedSample::class, 'retained_sample_id');
    }

    public function storageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class, 'storage_location_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
