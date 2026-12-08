<?php

namespace App\Models;

use App\Models\Concerns\IsAppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RetainedSample extends Model
{
    use IsAppendOnly;

    public $timestamps = false;

    protected $fillable = [
        'sample_id',
        'batch_id',
        'storage_location_id',
        'date_taken',
        'taken_by',
        'note',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'date_taken' => 'date',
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

    public function takenByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(SampleHistory::class, 'retained_sample_id')->orderByDesc('id');
    }

    public function latestHistory(): HasOne
    {
        return $this->hasOne(SampleHistory::class, 'retained_sample_id')->latestOfMany('id');
    }

    public function effectiveSampleId(): string
    {
        $latestCorrection = $this->histories
            ->first(fn (SampleHistory $h) => $h->corrected_sample_id !== null && $h->corrected_sample_id !== '');

        return $latestCorrection?->corrected_sample_id ?? $this->sample_id;
    }

    public function effectiveStorageLocation(): ?StorageLocation
    {
        $latestWithLoc = $this->histories
            ->first(fn (SampleHistory $h) => $h->storage_location_id !== null);

        return $latestWithLoc?->storageLocation ?? $this->storageLocation;
    }

    public function effectiveStatus(): string
    {
        $latest = $this->histories->first();

        return $latest?->event === 'used_up' ? 'used_up' : 'active';
    }
}
