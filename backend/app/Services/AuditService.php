<?php

namespace App\Services;

use App\Models\AuditLog;

class AuditService
{
    public function log(
        ?int $actorUserId,
        string $action,
        string $entityType,
        ?int $entityId = null,
        array $metadata = [],
        ?string $ipAddress = null
    ): AuditLog {
        return AuditLog::create([
            'actor_user_id' => $actorUserId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'metadata_json' => $metadata,
            'ip_address' => $ipAddress,
            'created_at' => now(),
        ]);
    }

    /**
     * Computes a compact old -> new field diff map for audit trail metadata.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<int, string>|null  $keys
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function computeDiff(array $before, array $after, ?array $keys = null): array
    {
        $targetKeys = $keys ?? array_unique(array_merge(array_keys($before), array_keys($after)));
        $changes = [];

        foreach ($targetKeys as $key) {
            $oldVal = $before[$key] ?? null;
            $newVal = $after[$key] ?? null;

            if ($this->normalizeDiffValue($oldVal) !== $this->normalizeDiffValue($newVal)) {
                $changes[$key] = [
                    'old' => $oldVal,
                    'new' => $newVal,
                ];
            }
        }

        return $changes;
    }

    private function normalizeDiffValue(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_numeric($value)) {
            return (string) (float) $value;
        }
        if (is_array($value)) {
            return json_encode($value);
        }

        return $value === null ? null : (string) $value;
    }
}
