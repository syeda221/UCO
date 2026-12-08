<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class StorageLocation extends Model
{
    use HasFactory;

    public const TYPES = ['tank', 'drum', 'warehouse', 'sample_store'];

    protected $fillable = [
        'code',
        'name',
        'type',
        'capacity_liters',
        'notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'capacity_liters' => 'float',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new LogicException('StorageLocation records cannot be deleted; deactivate instead.');
        });
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class, 'storage_location_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'tank' => 'Storage Tank',
            'drum' => 'Drum Bay',
            'warehouse' => 'Warehouse Zone',
            'sample_store' => 'Sample Store',
            default => ucfirst(str_replace('_', ' ', (string) $this->type)),
        };
    }
}
