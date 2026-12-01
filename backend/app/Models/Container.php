<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Container extends Model
{
    use HasFactory;

    public const STATUSES = ['active', 'damaged', 'retired'];
    public const CUSTODY_STATES = ['at_vendor', 'collected', 'at_depot', 'damaged', 'retired'];

    public const STANDARD_TIERS = [
        '10L Jerrycan' => 10,
        '15L Jerrycan' => 15,
        '20L Jerrycan' => 20,
        '25L Jerrycan' => 25,
        '50L Drum' => 50,
        '200L Steel Drum' => 200,
    ];

    protected $fillable = [
        'qr_code',
        'qualiplast_tier',
        'capacity_liters',
        'assigned_vendor_id',
        'status',
        'custody_state',
        'last_scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'capacity_liters' => 'float',
            'last_scanned_at' => 'datetime',
        ];
    }

    public function assignedVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'assigned_vendor_id');
    }

    public function collectionEvents(): HasMany
    {
        return $this->hasMany(CollectionEvent::class, 'container_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ContainerAssignment::class, 'container_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
