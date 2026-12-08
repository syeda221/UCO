<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\RetainedSample;
use App\Models\SampleHistory;
use App\Models\StorageLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RetainedSampleService
{
    public function __construct(private readonly AuditService $auditService) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createSample(
        Batch $batch,
        array $payload,
        int $actorUserId,
        ?string $ipAddress = null
    ): RetainedSample {
        return DB::transaction(function () use ($batch, $payload, $actorUserId, $ipAddress) {
            $locationId = (int) ($payload['storage_location_id'] ?? 0);
            $location = StorageLocation::find($locationId);
            if (! $location || ! $location->is_active || $location->type !== 'sample_store') {
                throw ValidationException::withMessages([
                    'storage_location_id' => 'Choose an active Sample Store location.',
                ]);
            }

            $rawSampleId = strtoupper(trim((string) ($payload['sample_id'] ?? '')));
            $now = now();
            $sampleId = $rawSampleId !== ''
                ? $rawSampleId
                : $this->nextSampleId((int) $now->format('Y'));

            $this->assertSampleIdUnique($sampleId);

            $dateTaken = (string) ($payload['date_taken'] ?? $now->toDateString());
            $note = isset($payload['note']) && trim((string) $payload['note']) !== ''
                ? trim((string) $payload['note'])
                : null;

            $sample = RetainedSample::create([
                'sample_id' => $sampleId,
                'batch_id' => $batch->id,
                'storage_location_id' => $location->id,
                'date_taken' => $dateTaken,
                'taken_by' => $actorUserId,
                'note' => $note,
                'created_at' => $now,
            ]);

            SampleHistory::create([
                'retained_sample_id' => $sample->id,
                'event' => 'created',
                'storage_location_id' => $location->id,
                'corrected_sample_id' => null,
                'reason' => $note ?? 'Initial retained sample recorded.',
                'created_by' => $actorUserId,
                'created_at' => $now,
            ]);

            $this->auditService->log(
                actorUserId: $actorUserId,
                action: 'retained_sample_created',
                entityType: 'retained_sample',
                entityId: $sample->id,
                metadata: [
                    'batch_id' => $batch->id,
                    'batch_code' => $batch->batch_code,
                    'sample_id' => $sample->sample_id,
                    'storage_location_id' => $location->id,
                    'storage_location_code' => $location->code,
                    'date_taken' => $dateTaken,
                ],
                ipAddress: $ipAddress
            );

            return $sample;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordHistoryEvent(
        Batch $batch,
        RetainedSample $sample,
        array $payload,
        int $actorUserId,
        ?string $ipAddress = null
    ): SampleHistory {
        if ($sample->batch_id !== $batch->id) {
            abort(404);
        }

        return DB::transaction(function () use ($batch, $sample, $payload, $actorUserId, $ipAddress) {
            $sample->load(['histories.storageLocation', 'storageLocation']);
            $event = (string) ($payload['event'] ?? '');
            if (! in_array($event, ['moved', 'used_up', 'correction'], true)) {
                throw ValidationException::withMessages(['event' => 'Invalid sample history event.']);
            }

            $reason = trim((string) ($payload['reason'] ?? ''));
            if (mb_strlen($reason) < 5) {
                throw ValidationException::withMessages(['reason' => 'Reason is required (min 5 characters).']);
            }

            if ($sample->effectiveStatus() === 'used_up' && $event !== 'correction') {
                throw ValidationException::withMessages([
                    'event' => 'This sample is already marked as used up.',
                ]);
            }

            $newLocationId = null;
            $correctedSampleId = null;

            if ($event === 'moved') {
                $targetLocId = (int) ($payload['storage_location_id'] ?? 0);
                $loc = StorageLocation::find($targetLocId);
                if (! $loc || ! $loc->is_active || $loc->type !== 'sample_store') {
                    throw ValidationException::withMessages([
                        'storage_location_id' => 'Choose an active Sample Store location.',
                    ]);
                }
                if ($sample->effectiveStorageLocation()?->id === $loc->id) {
                    throw ValidationException::withMessages([
                        'storage_location_id' => 'Sample is already at this storage location.',
                    ]);
                }
                $newLocationId = $loc->id;
            } elseif ($event === 'correction') {
                $rawNewId = strtoupper(trim((string) ($payload['corrected_sample_id'] ?? '')));
                if ($rawNewId !== '' && $rawNewId !== $sample->effectiveSampleId()) {
                    $this->assertSampleIdUnique($rawNewId, $sample->id);
                    $correctedSampleId = $rawNewId;
                }

                $targetLocId = (int) ($payload['storage_location_id'] ?? 0);
                if ($targetLocId > 0) {
                    $loc = StorageLocation::find($targetLocId);
                    if (! $loc || ! $loc->is_active || $loc->type !== 'sample_store') {
                        throw ValidationException::withMessages([
                            'storage_location_id' => 'Choose an active Sample Store location.',
                        ]);
                    }
                    $newLocationId = $loc->id;
                }

                if ($correctedSampleId === null && $newLocationId === null) {
                    throw ValidationException::withMessages([
                        'corrected_sample_id' => 'Provide a corrected Sample ID or a new Sample Store location.',
                    ]);
                }
            }

            $now = now();
            $history = SampleHistory::create([
                'retained_sample_id' => $sample->id,
                'event' => $event,
                'storage_location_id' => $newLocationId,
                'corrected_sample_id' => $correctedSampleId,
                'reason' => $reason,
                'created_by' => $actorUserId,
                'created_at' => $now,
            ]);

            $this->auditService->log(
                actorUserId: $actorUserId,
                action: 'retained_sample_' . $event,
                entityType: 'retained_sample',
                entityId: $sample->id,
                metadata: [
                    'batch_id' => $batch->id,
                    'batch_code' => $batch->batch_code,
                    'sample_id' => $sample->effectiveSampleId(),
                    'event' => $event,
                    'storage_location_id' => $newLocationId,
                    'corrected_sample_id' => $correctedSampleId,
                    'reason' => $reason,
                ],
                ipAddress: $ipAddress
            );

            return $history;
        });
    }

    public function hasActiveSample(Batch $batch): bool
    {
        $batch->loadMissing('retainedSamples.histories');

        return $batch->retainedSamples->contains(
            fn (RetainedSample $s) => $s->effectiveStatus() !== 'used_up'
        );
    }

    private function assertSampleIdUnique(string $sampleId, ?int $ignoreSamplePk = null): void
    {
        $existsPrimary = RetainedSample::query()
            ->where('sample_id', $sampleId)
            ->when($ignoreSamplePk !== null, fn ($q) => $q->where('id', '!=', $ignoreSamplePk))
            ->exists();

        $existsCorrected = SampleHistory::query()
            ->where('corrected_sample_id', $sampleId)
            ->when($ignoreSamplePk !== null, fn ($q) => $q->where('retained_sample_id', '!=', $ignoreSamplePk))
            ->exists();

        if ($existsPrimary || $existsCorrected) {
            throw ValidationException::withMessages([
                'sample_id' => "Sample ID '{$sampleId}' is already in use.",
            ]);
        }
    }

    private function nextSampleId(int $year): string
    {
        $prefix = "SMP-{$year}-";
        $latest = RetainedSample::query()
            ->where('sample_id', 'like', "{$prefix}%")
            ->lockForUpdate()
            ->orderByDesc('sample_id')
            ->value('sample_id');

        $nextSeq = 1;
        if (is_string($latest) && preg_match('/^SMP-\d{4}-(\d+)$/', $latest, $m)) {
            $nextSeq = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }
}
