<?php

namespace App\Models;

use App\Models\Concerns\IsAppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LabResult extends Model
{
    use IsAppendOnly;

    public const SOURCES = ['gsa', 'private_lab', 'in_house'];

    public $timestamps = false;

    protected $fillable = [
        'collection_event_id',
        'batch_id',
        'ffa_percent',
        'miu_percent',
        'karl_fischer_percent',
        'test_source',
        'lab_name',
        'report_ref',
        'test_date',
        'certificate_path',
        'certificate_original_name',
        'certificate_sha256',
        'certificate_uploaded_at',
        'lab_fee_ghs',
        'notes',
        'supersedes_lab_result_id',
        'supersede_reason',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'ffa_percent' => 'float',
            'miu_percent' => 'float',
            'karl_fischer_percent' => 'float',
            'test_date' => 'date',
            'certificate_uploaded_at' => 'datetime',
            'lab_fee_ghs' => 'float',
            'created_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    public function collectionEvent(): BelongsTo
    {
        return $this->belongsTo(CollectionEvent::class, 'collection_event_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_lab_result_id');
    }

    public function supersededBy(): HasOne
    {
        return $this->hasOne(self::class, 'supersedes_lab_result_id');
    }

    public function isSuperseded(): bool
    {
        return $this->supersededBy !== null;
    }

    public function sourceLabel(): string
    {
        return match ($this->test_source) {
            'gsa' => 'GSA',
            'private_lab' => 'Private Lab',
            'in_house' => 'In-house (Karl Fischer)',
            default => ucfirst((string) $this->test_source),
        };
    }
}
