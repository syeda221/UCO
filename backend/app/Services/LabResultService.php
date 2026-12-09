<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\BatchStatusHistory;
use App\Models\CollectionEvent;
use App\Models\LabResult;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LabResultService
{
    public function __construct(private readonly AuditService $auditService) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordResult(
        array $payload,
        ?UploadedFile $certificateFile,
        int $actorUserId,
        ?string $ipAddress = null
    ): LabResult {
        return DB::transaction(function () use ($payload, $certificateFile, $actorUserId, $ipAddress) {
            $batchId = ! empty($payload['batch_id']) ? (int) $payload['batch_id'] : null;
            $collectionId = ! empty($payload['collection_event_id']) ? (int) $payload['collection_event_id'] : null;

            if (($batchId === null && $collectionId === null) || ($batchId !== null && $collectionId !== null)) {
                throw ValidationException::withMessages([
                    'target' => 'Lab result must apply to exactly one Batch or one Collection Event.',
                ]);
            }

            $batch = $batchId ? Batch::findOrFail($batchId) : null;
            $collection = $collectionId ? CollectionEvent::findOrFail($collectionId) : null;

            $ffa = $this->nullablePercent($payload['ffa_percent'] ?? null, 'ffa_percent');
            $miu = $this->nullablePercent($payload['miu_percent'] ?? null, 'miu_percent');
            $kf = $this->nullablePercent($payload['karl_fischer_percent'] ?? null, 'karl_fischer_percent');

            if ($ffa === null && $miu === null && $kf === null) {
                throw ValidationException::withMessages([
                    'ffa_percent' => 'Enter at least one reading: FFA %, MIU %, or Karl Fischer %.',
                ]);
            }

            $source = (string) ($payload['test_source'] ?? '');
            if (! in_array($source, LabResult::SOURCES, true)) {
                throw ValidationException::withMessages(['test_source' => 'Invalid test source.']);
            }

            $labName = isset($payload['lab_name']) && trim((string) $payload['lab_name']) !== ''
                ? trim((string) $payload['lab_name'])
                : null;
            if ($source === 'private_lab' && $labName === null) {
                throw ValidationException::withMessages([
                    'lab_name' => 'Lab name is required when test source is Private Lab.',
                ]);
            }

            $testDate = (string) ($payload['test_date'] ?? '');
            $today = now()->toDateString();
            if ($testDate === '' || $testDate > $today) {
                throw ValidationException::withMessages([
                    'test_date' => 'Test date is required and cannot be in the future.',
                ]);
            }

            $targetDate = $batch
                ? $batch->created_at?->toDateString()
                : $collection?->collected_at?->toDateString();

            if ($targetDate && $testDate < $targetDate && empty($payload['confirm_early_date'])) {
                throw ValidationException::withMessages([
                    'confirm_early_date' => "Test date ({$testDate}) is earlier than the record date ({$targetDate}). Tick confirmation to proceed.",
                ]);
            }

            if (in_array($source, ['gsa', 'private_lab'], true) && $certificateFile === null) {
                throw ValidationException::withMessages([
                    'certificate' => 'Certificate upload (PDF, JPG, or PNG) is required for GSA and Private Lab results.',
                ]);
            }

            $supersedesId = ! empty($payload['supersedes_lab_result_id'])
                ? (int) $payload['supersedes_lab_result_id']
                : null;
            $supersedeReason = isset($payload['supersede_reason']) && trim((string) $payload['supersede_reason']) !== ''
                ? trim((string) $payload['supersede_reason'])
                : null;

            if ($supersedesId !== null) {
                $original = LabResult::with('supersededBy')->findOrFail($supersedesId);
                if ($original->batch_id !== $batchId || $original->collection_event_id !== $collectionId) {
                    throw ValidationException::withMessages([
                        'supersedes_lab_result_id' => 'Superseded result must belong to the same batch or collection.',
                    ]);
                }
                if ($original->isSuperseded()) {
                    throw ValidationException::withMessages([
                        'supersedes_lab_result_id' => 'Only the current non-superseded result can be superseded.',
                    ]);
                }
                if ($supersedeReason === null || mb_strlen($supersedeReason) < 5) {
                    throw ValidationException::withMessages([
                        'supersede_reason' => 'A supersede reason (min 5 characters) is required.',
                    ]);
                }
            }

            $certPath = null;
            $certOrigName = null;
            $certSha256 = null;
            $certUploadedAt = null;
            $now = now();

            if ($certificateFile !== null) {
                $certSha256 = hash_file('sha256', $certificateFile->getRealPath());
                $duplicateExists = LabResult::where('certificate_sha256', $certSha256)->exists();
                if ($duplicateExists && empty($payload['confirm_duplicate_file'])) {
                    throw ValidationException::withMessages([
                        'confirm_duplicate_file' => 'This exact certificate file has already been uploaded. Tick confirmation to reuse it.',
                    ]);
                }

                $certPath = Storage::disk('local')->putFile('lab-certificates', $certificateFile);
                $certOrigName = $certificateFile->getClientOriginalName();
                $certUploadedAt = $now;
            }

            $labFee = isset($payload['lab_fee_ghs']) && $payload['lab_fee_ghs'] !== '' && $payload['lab_fee_ghs'] !== null
                ? round((float) $payload['lab_fee_ghs'], 2)
                : null;

            $result = LabResult::create([
                'collection_event_id' => $collectionId,
                'batch_id' => $batchId,
                'ffa_percent' => $ffa,
                'miu_percent' => $miu,
                'karl_fischer_percent' => $kf,
                'test_source' => $source,
                'lab_name' => $labName,
                'report_ref' => isset($payload['report_ref']) && trim((string) $payload['report_ref']) !== ''
                    ? trim((string) $payload['report_ref'])
                    : null,
                'test_date' => $testDate,
                'certificate_path' => $certPath,
                'certificate_original_name' => $certOrigName,
                'certificate_sha256' => $certSha256,
                'certificate_uploaded_at' => $certUploadedAt,
                'lab_fee_ghs' => $labFee,
                'notes' => isset($payload['notes']) && trim((string) $payload['notes']) !== ''
                    ? trim((string) $payload['notes'])
                    : null,
                'supersedes_lab_result_id' => $supersedesId,
                'supersede_reason' => $supersedeReason,
                'created_by' => $actorUserId,
                'created_at' => $now,
            ]);

            // FR-D07 / FR-A10: First batch lab result transitions status from in_storage -> lab_tested.
            if ($batch !== null) {
                $currentStatus = $batch->latestStatusHistory()->value('status') ?? 'in_storage';
                if ($currentStatus === 'in_storage') {
                    BatchStatusHistory::create([
                        'batch_id' => $batch->id,
                        'status' => 'lab_tested',
                        'changed_by' => $actorUserId,
                        'note' => "Automatic status update on lab result #{$result->id} ({$result->sourceLabel()}).",
                        'created_at' => $now,
                    ]);
                }
            }

            $this->auditService->log(
                actorUserId: $actorUserId,
                action: $supersedesId ? 'lab_result_superseded' : 'lab_result_created',
                entityType: 'lab_result',
                entityId: $result->id,
                metadata: [
                    'batch_id' => $batchId,
                    'collection_event_id' => $collectionId,
                    'test_source' => $source,
                    'test_date' => $testDate,
                    'ffa_percent' => $ffa,
                    'miu_percent' => $miu,
                    'karl_fischer_percent' => $kf,
                    'supersedes_lab_result_id' => $supersedesId,
                    'certificate_sha256' => $certSha256,
                ],
                ipAddress: $ipAddress
            );

            return $result;
        });
    }

    private function nullablePercent(mixed $value, string $field): ?float
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        $num = (float) $value;
        if ($num < 0 || $num > 100) {
            throw ValidationException::withMessages([
                $field => 'Percentage must be between 0 and 100.',
            ]);
        }

        return round($num, 2);
    }
}
