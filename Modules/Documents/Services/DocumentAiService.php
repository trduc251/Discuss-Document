<?php

namespace Modules\Documents\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Documents\Enums\AiDecisionStatus;
use Modules\Documents\Enums\AiJobStatus;
use Modules\Documents\Enums\AiSuggestionType;
use Modules\Documents\Enums\AiTaskCode;
use Modules\Documents\Jobs\RunDocumentAiJob;
use Modules\Documents\Models\AiJob;
use Modules\Documents\Models\AiSuggestion;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\Folder;
use Modules\Documents\Models\MetadataSchema;

final class DocumentAiService
{
    public function __construct(
        private readonly DocumentAccessService $access,
        private readonly DocumentService $documents,
        private readonly MetadataService $metadata,
    ) {}

    public function requestAiJob(
        int $actorId,
        Document $doc,
        DocumentVersion $version,
        AiTaskCode $taskCode,
        ?string $schemaCode,
        string $idempotencyKey
    ): AiJob {
        abort_unless($doc->status->value === 'active', 409, 'Chỉ chạy AI cho tài liệu đang hoạt động.');
        abort_unless($this->access->canOnDocument($actorId, $doc, 'view'), 404);
        abort_unless($version->document_id == $doc->id, 404);

        $existing = AiJob::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            abort_if($existing->document_id != $doc->id || $existing->version_id != $version->id || $existing->task_code !== $taskCode, 409);

            return $existing;
        }

        $snapshotPayload = json_encode([
            'document_id' => $doc->id,
            'version_id' => $version->id,
            'sha256' => $version->sha256,
            'task_code' => $taskCode->value,
            'schema_code' => $schemaCode,
            'row_version' => $doc->row_version,
        ], JSON_UNESCAPED_UNICODE);

        $job = AiJob::forceCreate([
            'document_id' => $doc->id,
            'version_id' => $version->id,
            'task_code' => $taskCode->value,
            'requested_by' => $actorId,
            'idempotency_key' => $idempotencyKey,
            'input_snapshot_hash' => hash('sha256', (string) $snapshotPayload),
            'schema_version' => 'v1',
            'status' => AiJobStatus::Queued->value,
            'output_payload' => $schemaCode ? ['requested_schema_code' => $schemaCode] : null,
        ]);

        DB::table('doc_audit_logs')->insert([
            'entity_type' => 'document',
            'entity_id' => $doc->id,
            'actor_id' => $actorId,
            'action' => 'ai_job_queued',
            'after_state' => json_encode([
                'ai_job_id' => $job->id,
                'task_code' => $taskCode->value,
                'version_id' => $version->id,
                'schema_code' => $schemaCode,
            ]),
            'created_at' => now(),
        ]);

        RunDocumentAiJob::dispatch($job->id)->onQueue('documents')->afterCommit();

        return $job;
    }

    public function decideSuggestion(int $actorId, int $suggestionId, string $decision, ?string $reason = null, array $overrides = []): AiSuggestion
    {
        if (! in_array($decision, ['accept', 'reject'], true)) {
            throw ValidationException::withMessages(['decision' => 'Quyết định không hợp lệ (accept/reject).']);
        }

        return DB::transaction(function () use ($actorId, $suggestionId, $decision, $reason, $overrides) {
            $suggestion = AiSuggestion::lockForUpdate()->findOrFail($suggestionId);
            $doc = Document::lockForUpdate()->findOrFail($suggestion->document_id);

            abort_unless($this->access->canOnDocument($actorId, $doc, 'manage') || (int) $doc->owner_id === $actorId, 403);

            if ($suggestion->decision_status !== AiDecisionStatus::Pending) {
                abort(409, 'Đề xuất AI này đã được xử lý trước đó hoặc đã hết hạn.');
            }

            if ($doc->status->value !== 'active' || (int) $suggestion->version_id !== (int) $doc->current_version_id) {
                $suggestion->forceFill([
                    'decision_status' => AiDecisionStatus::Expired->value,
                    'decision_reason' => 'Nguồn hoặc phiên bản hiện hành đã thay đổi trước khi xác nhận.',
                    'decided_by' => $actorId,
                    'decided_at' => now(),
                ])->save();
                abort(409, 'Đề xuất AI đã hết hiệu lực do tài liệu đã thay đổi phiên bản hoặc trạng thái.');
            }

            if ($decision === 'reject') {
                $suggestion->forceFill([
                    'decision_status' => AiDecisionStatus::Rejected->value,
                    'decision_reason' => mb_substr((string) ($reason ?? 'Người dùng từ chối đề xuất'), 0, 255),
                    'decided_by' => $actorId,
                    'decided_at' => now(),
                ])->save();

                $this->audit($actorId, (int) $doc->id, 'ai_suggestion_reject', [
                    'suggestion_id' => $suggestion->id,
                    'type' => $suggestion->suggestion_type->value,
                ], $reason);

                return $suggestion;
            }

            $payload = is_array($suggestion->payload_json) ? $suggestion->payload_json : [];
            $effectiveDocType = $suggestion->suggested_doc_type;
            $effectiveFolderId = $suggestion->suggested_folder_id;
            $wasOverridden = false;
            if ($suggestion->suggestion_type === AiSuggestionType::ClassifyFolder) {
                $allowedTypes = ['invoice', 'purchase_order', 'contract', 'meeting_minutes', 'hr_policy', 'technical_spec'];
                if (! empty($overrides['doc_type']) && in_array($overrides['doc_type'], $allowedTypes, true)) {
                    $wasOverridden = $wasOverridden || ($overrides['doc_type'] !== $suggestion->suggested_doc_type);
                    $effectiveDocType = (string) $overrides['doc_type'];
                }
                if (isset($overrides['folder_id']) && (int) $overrides['folder_id'] > 0) {
                    $wasOverridden = $wasOverridden || ((int) $overrides['folder_id'] !== (int) $suggestion->suggested_folder_id);
                    $effectiveFolderId = (int) $overrides['folder_id'];
                }
                if ($effectiveFolderId) {
                    $targetFolder = Folder::where('status', 'active')->find($effectiveFolderId);
                    if (! $targetFolder || ! $this->access->canOnFolder($actorId, $targetFolder, 'upload')) {
                        throw ValidationException::withMessages([
                            'folder' => 'Bạn không có quyền di chuyển tài liệu tới thư mục đích được chọn.',
                        ]);
                    }
                    // Fix D-07: Do NOT expire sibling DOC-AI-02 suggestions when accepting DOC-AI-01 folder move.
                    $this->documents->moveDocument($actorId, (int) $doc->id, (int) $targetFolder->id, true, false);
                }
                if (! empty($effectiveDocType)) {
                    $doc->fresh()?->forceFill(['doc_type_code' => $effectiveDocType])->save();
                }
            } elseif ($suggestion->suggestion_type === AiSuggestionType::ExtractMetadata) {
                $schemaCode = (string) ($payload['schema_code'] ?? $doc->doc_type_code ?? 'invoice');
                $this->metadata->ensureDefaultSchemas();
                $schema = MetadataSchema::where('code', $schemaCode)->first();
                if (! $schema) {
                    throw ValidationException::withMessages(['schema' => "Không tìm thấy schema metadata '{$schemaCode}'."]);
                }
                $version = DocumentVersion::findOrFail($suggestion->version_id);
                $fields = is_array($payload['fields'] ?? null) ? $payload['fields'] : [];
                $this->metadata->saveVersionMetadata($actorId, $doc, $version, (int) $schema->id, $fields, 'draft', (int) $suggestion->id);
            }

            $suggestion->forceFill([
                'decision_status' => AiDecisionStatus::Accepted->value,
                'decision_reason' => mb_substr((string) ($reason ?? ($wasOverridden ? 'Người dùng chấp nhận kèm chỉnh sửa nhãn/thư mục' : 'Đã chấp nhận đề xuất AI')), 0, 255),
                'decided_by' => $actorId,
                'decided_at' => now(),
            ])->save();

            $this->audit($actorId, (int) $doc->id, $wasOverridden ? 'ai_suggestion_override' : 'ai_suggestion_accept', [
                'suggestion_id' => $suggestion->id,
                'type' => $suggestion->suggestion_type->value,
                'ai_suggested_folder_id' => $suggestion->suggested_folder_id,
                'ai_suggested_doc_type' => $suggestion->suggested_doc_type,
                'applied_folder_id' => $effectiveFolderId,
                'applied_doc_type' => $effectiveDocType,
                'overridden' => $wasOverridden,
            ], $reason);

            return $suggestion;
        });
    }

    public function expirePendingSuggestions(int $documentId, string $reason): void
    {
        AiSuggestion::where('document_id', $documentId)
            ->where('decision_status', AiDecisionStatus::Pending->value)
            ->update([
                'decision_status' => AiDecisionStatus::Expired->value,
                'decision_reason' => mb_substr($reason, 0, 255),
                'decided_at' => now(),
            ]);
    }

    private function audit(int $actorId, int $documentId, string $action, array $after = [], ?string $reason = null): void
    {
        DB::table('doc_audit_logs')->insert([
            'entity_type' => 'document',
            'entity_id' => $documentId,
            'actor_id' => $actorId,
            'action' => $action,
            'after_state' => json_encode($after),
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}
