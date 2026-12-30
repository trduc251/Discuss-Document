<?php

namespace Modules\Discuss\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AuditLogger
{
    public function log(
        int $entityId,
        string $action,
        array $afterState = [],
        ?string $reason = null,
        ?array $beforeState = null,
        string $entityType = 'channel',
        ?int $actorId = null
    ): void {
        DB::table('dsc_audit_logs')->insert([
            'entity_type' => Str::limit($entityType, 60, ''),
            'entity_id' => $entityId,
            'actor_id' => $actorId ?? auth()->id(),
            'action' => Str::limit($action, 40, ''),
            'before_state' => $beforeState !== null ? json_encode($beforeState, JSON_UNESCAPED_UNICODE) : null,
            'after_state' => json_encode($afterState, JSON_UNESCAPED_UNICODE),
            'reason' => $reason !== null && trim($reason) !== '' ? Str::limit(trim($reason), 255, '') : null,
            'created_at' => now(),
        ]);
    }
}
