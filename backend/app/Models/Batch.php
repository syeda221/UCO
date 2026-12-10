<?php

namespace App\Models;

use App\Models\Concerns\IsAppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Batch extends Model
{
    use IsAppendOnly;

    public const MODES = ['segregated', 'mass_balance'];
    public const STATUSES = ['in_storage', 'lab_tested', 'depleted'];

    public $timestamps = false;

    protected $fillable = [
        'batch_code',
        'mode',
        'storage_location_id',
        'total_liters',
        'total_kg',
        'collection_count',
        'vendor_count',
        'has_animal_origin',
        'weighted_ffa',
        'weighted_miu',
        'readings_missing_pct',
        'notes',
        'created_by',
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
            'created_at' => 'datetime',
        ];
    }

    public function storageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class, 'storage_location_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function batchCollections(): HasMany
    {
        return $this->hasMany(BatchCollection::class, 'batch_id');
    }

    public function vendorSummaries(): HasMany
    {
        return $this->hasMany(BatchVendorSummary::class, 'batch_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(BatchStatusHistory::class, 'batch_id')->orderByDesc('id');
    }

    public function latestStatusHistory(): HasOne
    {
        return $this->hasOne(BatchStatusHistory::class, 'batch_id')->latestOfMany('id');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(BatchCorrection::class, 'batch_id')->orderByDesc('id');
    }

    public function effectiveResults(): HasMany
    {
        return $this->hasMany(BatchEffectiveResult::class, 'batch_id')->orderByDesc('id');
    }

    public function latestEffectiveResult(): HasOne
    {
        return $this->hasOne(BatchEffectiveResult::class, 'batch_id')->latestOfMany('id');
    }

    public function retainedSamples(): HasMany
    {
        return $this->hasMany(RetainedSample::class, 'batch_id')->orderByDesc('id');
    }

    public function labResults(): HasMany
    {
        return $this->hasMany(LabResult::class, 'batch_id')
            ->orderByDesc('test_date')
            ->orderByDesc('id');
    }

    public function stockLedgerEntries(): HasMany
    {
        return $this->hasMany(StockLedgerEntry::class, 'batch_id');
    }

    public function modeLabel(): string
    {
        return $this->mode === 'mass_balance' ? 'Mass Balance' : 'Segregated';
    }

    public function currentStatus(): string
    {
        return $this->latestStatusHistory?->status ?? 'in_storage';
    }

    public function currentStatusLabel(): string
    {
        return match ($this->currentStatus()) {
            'lab_tested' => 'Lab Tested',
            'depleted' => 'Depleted',
            default => 'In Storage',
        };
    }
}
