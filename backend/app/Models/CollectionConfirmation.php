<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CollectionConfirmation extends Model
{
    public const STATUSES = ['pending', 'confirmed', 'disputed', 'failed'];

    protected $fillable = [
        'collection_event_id',
        'token',
        'status',
        'channel',
        'recipient_phone',
        'expires_at',
        'responded_at',
        'dispute_reason',
        'responded_ip',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    public function collectionEvent(): BelongsTo
    {
        return $this->belongsTo(CollectionEvent::class, 'collection_event_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
