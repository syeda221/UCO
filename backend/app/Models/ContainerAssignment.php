<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContainerAssignment extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'container_id',
        'from_vendor_id',
        'to_vendor_id',
        'assigned_by_user_id',
        'action',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class, 'container_id');
    }

    public function fromVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'from_vendor_id');
    }

    public function toVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'to_vendor_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }
}
