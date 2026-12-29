<?php

namespace Modules\Documents\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\Folder;
use Modules\Documents\Enums\AiTaskCode;
use Modules\Documents\Jobs\AnalyzeSnapshot;
use Modules\Documents\Models\AiJob;

final class AiAssistant
{
    public function sample(string $text): array
    {
        return ['text' => $text, 'folders' => [1 => 'Hóa đơn', 2 => 'Hợp đồng', 3 => 'Biên bản', 4 => 'Đơn mua hàng']];
    }

    public function snapshot(int $id, int $userId, bool $lock = false): ?array
    {
        if (! app()->environment('local', 'testing') || ! User::find($userId)?->can('access Documents')) {
            return null;
        }
        $access = app(DocumentAccessService::class);
        $document = Document::where('owner_id', $userId)->when($lock, fn ($q) => $q->lockForUpdate())->find($id);
        if (! $document || ! $access->canAccessDocument($userId, $document)) {
            return null;
        }
        $version = $document->versions()->where('storage_status', 'stored')
            ->where('render_status', 'ready')->find($document->current_version_id);
        if (! $version || ! preg_match('/^[a-f0-9]{64}$/D', $version->sha256)
            || $version->markdown_path !== 'documents/preview/'.$version->sha256.'.md') {
            return null;
        }
        $preview = Storage::disk('local')->get($version->markdown_path);
        if (! is_string($preview) || ! mb_check_encoding($preview, 'UTF-8')) {
            return null;
        }
        $text = mb_substr(str_replace(["\r\n", "\r"], "\n", $preview), 0, 16000);
        $folders = Folder::where('owner_id', $userId)->where('status', 'active')->orderBy('id')->pluck('name', 'id')->all();
        $hash = hash('sha256', json_encode([DocumentAnalyzer::VERSION, $version->id, $version->sha256,
            hash('sha256', $preview), $document->row_version, $access->effectiveGrantTuplesForDocument($document), $folders], JSON_THROW_ON_ERROR));

        return compact('text', 'folders', 'hash') + ['version' => $version->id,
            'title' => $document->title.' · v'.$version->version_no];
    }

    public function analyze(array $source, AiTaskCode $task): array
    {
        return (new DocumentAnalyzer)->analyze($source['text'], $source['folders'], $task === AiTaskCode::ExtractMetadata);
    }

    private function saveProposals(AiJob $job, array $output): void
    {
        $job->suggestions()->forceCreate([
            'document_id' => $job->document_id, 'version_id' => $job->version_id,
            'suggestion_type' => $job->task_code === AiTaskCode::ClassifyFolder ? 'classify_folder' : 'extract_metadata',
            'suggested_folder_id' => $output['folder_id'] ?? null, 'suggested_doc_type' => $output['type'],
            'payload_json' => $output,
        ]);
    }

    public function enqueue(int $id, int $userId): void
    {
        DB::transaction(function () use ($id, $userId) {
            $source = $this->snapshot($id, $userId, true);
            abort_unless($source, 404);
            foreach (AiTaskCode::cases() as $task) {
                $key = hash('sha256', implode('|', [$task->value, $id, $userId, $source['hash']]));
                $job = AiJob::where('idempotency_key', $key)->first();
                if ($job && ! in_array($job->status->value, ['failed', 'expired'], true)) {
                    continue;
                }
                $job ??= new AiJob;
                $job->forceFill([
                    'document_id' => $id, 'requested_by' => $userId, 'task_code' => $task,
                    'version_id' => $source['version'],
                    'idempotency_key' => $key, 'input_snapshot_hash' => $source['hash'],
                    'status' => 'queued', 'model_version' => DocumentAnalyzer::VERSION,
                    'error_message' => null, 'started_at' => null, 'finished_at' => null,
                ])->save();
                AnalyzeSnapshot::dispatch($job->id)->afterCommit();
            }
        });
    }

    public function process(int $jobId): void
    {
        DB::transaction(function () use ($jobId) {
            $job = AiJob::find($jobId);
            if (! $job || $job->status->value !== 'queued') {
                return;
            }
            // Same lock order as review and enqueue. Queue payloads contain only an ID.
            $source = $this->snapshot($job->document_id, $job->requested_by, true);
            $job = AiJob::lockForUpdate()->find($jobId);
            if (! $job || $job->status->value !== 'queued') {
                return;
            }
            if (! $source || $source['hash'] !== $job->input_snapshot_hash) {
                $job->forceFill(['status' => 'expired', 'finished_at' => now()])->save();

                return;
            }
            $job->forceFill(['started_at' => now(), 'status' => 'running'])->save();
            $output = $this->analyze($source, $job->task_code);
            if (! isset($output['reason'])) {
                $this->saveProposals($job, $output);
            }
            $job->forceFill(['status' => isset($output['reason']) ? 'abstained' : 'proposed',
                'finished_at' => now(), 'output_payload' => $output])->save();
        });
    }

    public function review(int $id, int $userId, array $data): void
    {
        DB::transaction(function () use ($id, $userId, $data) {
            $source = $this->snapshot($id, $userId, true);
            abort_unless($source, 404);
            $job = AiJob::where('document_id', $id)->where('requested_by', $userId)
                ->lockForUpdate()->findOrFail($data['job']);
            abort_unless($job->status->value === 'proposed' && $job->input_snapshot_hash === $source['hash'], 409);
            $decision = ['decided_by' => $userId, 'decision_status' => $data['decision'],
                'decision_reason' => $data['reason'] ?? null, 'decided_at' => now()->toDateTimeString()];
            $proposal = $job->suggestions()->lockForUpdate()->firstOrFail();
            abort_unless($proposal->decision_status->value === 'pending', 409);
            $proposal->forceFill($decision)->save();
            DB::table('doc_audit_logs')->insert([
                'actor_id' => $userId, 'entity_type' => 'document', 'entity_id' => $id, 'created_at' => now(),
                'action' => 'ai_review', 'after_state' => json_encode(['job' => $job->id,
                    'proposal' => $proposal->id ?? null, 'decision' => $data['decision']], JSON_THROW_ON_ERROR),
            ]);
        });
    }
}
