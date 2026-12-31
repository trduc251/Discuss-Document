<?php

namespace Modules\Documents\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Modules\Documents\Enums\AiDecisionStatus;
use Modules\Documents\Enums\AiJobStatus;
use Modules\Documents\Enums\AiSuggestionType;
use Modules\Documents\Enums\AiTaskCode;
use Modules\Documents\Models\AiJob;
use Modules\Documents\Models\AiSuggestion;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\Folder;
use Modules\Documents\Services\DocumentAccessService;

final class RunDocumentAiJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 45;

    public function __construct(public int $aiJobId) {}

    public function handle(DocumentAccessService $access): void
    {
        $job = AiJob::find($this->aiJobId);
        if (! $job || in_array($job->status, [AiJobStatus::Proposed, AiJobStatus::Abstained, AiJobStatus::Expired], true)) {
            return;
        }

        $doc = Document::find($job->document_id);
        $version = DocumentVersion::find($job->version_id);
        if (! $doc || ! $version || $doc->status->value !== 'active' || (int) $doc->current_version_id !== (int) $version->id) {
            $job->forceFill([
                'status' => AiJobStatus::Expired->value,
                'error_message' => 'Tài liệu hoặc phiên bản đã thay đổi trước khi worker xử lý.',
                'finished_at' => now(),
            ])->save();

            return;
        }

        if (! $access->canOnDocument((int) $job->requested_by, $doc, 'view')) {
            $job->forceFill([
                'status' => AiJobStatus::Expired->value,
                'error_message' => 'Người yêu cầu không còn quyền truy cập tài liệu.',
                'finished_at' => now(),
            ])->save();

            return;
        }

        $job->forceFill(['status' => AiJobStatus::Running->value, 'started_at' => now()])->save();

        $text = $this->readVersionText($version);
        if ($text === null || trim($text) === '') {
            $job->forceFill([
                'status' => AiJobStatus::Abstained->value,
                'confidence' => 0.0,
                'output_payload' => ['abstained' => true, 'unknown_reason' => 'Tệp chưa có văn bản đã parse để suy luận AI.'],
                'finished_at' => now(),
            ])->save();

            return;
        }

        $allowedFolders = $access->visibleFoldersQuery((int) $job->requested_by, 'upload')
            ->orderBy('id')
            ->get(['id', 'name', 'code', 'parent_id', 'visibility'])
            ->map(fn (Folder $f) => [
                'id' => $f->id,
                'name' => $f->name,
                'code' => $f->code,
                'parent_id' => $f->parent_id,
                'visibility' => $f->visibility->value,
            ])
            ->values()
            ->all();

        $existingPayload = is_array($job->output_payload) ? $job->output_payload : [];
        $schemaCode = $existingPayload['requested_schema_code'] ?? $doc->doc_type_code ?? 'invoice';

        $requestPayload = [
            'task_code' => $job->task_code->value,
            'document_id' => $doc->id,
            'version_id' => $version->id,
            'title' => $doc->title,
            'filename' => $version->original_filename,
            'text' => mb_substr($text, 0, 24000, 'UTF-8'),
            'schema_code' => $schemaCode,
            'allowed_folders' => $allowedFolders,
            'input_snapshot_hash' => $job->input_snapshot_hash,
        ];

        $response = $this->invokeLocalPython($requestPayload);

        // Re-check source & ACL after inference before publishing result.
        $freshDoc = Document::find($job->document_id);
        if (! $freshDoc || $freshDoc->status->value !== 'active' || (int) $freshDoc->current_version_id !== (int) $version->id ||
            ! $access->canOnDocument((int) $job->requested_by, $freshDoc, 'view')) {
            $job->forceFill([
                'status' => AiJobStatus::Expired->value,
                'error_message' => 'Tài liệu hoặc quyền đã thay đổi trong lúc AI đang chạy.',
                'finished_at' => now(),
            ])->save();

            return;
        }

        if ($response === null || ! empty($response['error'])) {
            $job->forceFill([
                'status' => AiJobStatus::Failed->value,
                'error_message' => mb_substr((string) ($response['error'] ?? 'Không gọi được mô hình AI nội bộ.'), 0, 1000),
                'finished_at' => now(),
            ])->save();

            return;
        }

        $abstained = ! empty($response['abstained']);
        $confidence = isset($response['confidence']) ? (float) $response['confidence'] : 0.0;

        $job->forceFill([
            'model_version' => (string) ($response['model_version'] ?? 'unknown'),
            'checkpoint_sha256' => isset($response['checkpoint_sha256']) ? mb_substr((string) $response['checkpoint_sha256'], 0, 64) : null,
            'schema_version' => (string) ($response['schema_version'] ?? 'v1'),
            'status' => $abstained ? AiJobStatus::Abstained->value : AiJobStatus::Proposed->value,
            'confidence' => max(0.0, min(1.0, $confidence)),
            'output_payload' => $response,
            'error_message' => null,
            'finished_at' => now(),
        ])->save();

        if (! $abstained) {
            $type = $job->task_code === AiTaskCode::ClassifyFolder
                ? AiSuggestionType::ClassifyFolder->value
                : AiSuggestionType::ExtractMetadata->value;

            $suggestedFolderId = null;
            if ($job->task_code === AiTaskCode::ClassifyFolder && ! empty($response['folder_candidates'][0]['folder_id'])) {
                $candidateId = (int) $response['folder_candidates'][0]['folder_id'];
                $allowedIds = array_column($allowedFolders, 'id');
                if (in_array($candidateId, $allowedIds, true)) {
                    $suggestedFolderId = $candidateId;
                }
            }

            AiSuggestion::forceCreate([
                'ai_job_id' => $job->id,
                'document_id' => $doc->id,
                'version_id' => $version->id,
                'suggestion_type' => $type,
                'suggested_folder_id' => $suggestedFolderId,
                'suggested_doc_type' => $response['predicted_doc_type'] ?? $response['schema_code'] ?? null,
                'payload_json' => $response,
                'decision_status' => AiDecisionStatus::Pending->value,
            ]);
        }
    }

    public function failed(?\Throwable $e): void
    {
        AiJob::whereKey($this->aiJobId)
            ->whereIn('status', [AiJobStatus::Queued->value, AiJobStatus::Running->value])
            ->update([
                'status' => AiJobStatus::Failed->value,
                'error_message' => mb_substr($e?->getMessage() ?? 'Lỗi không xác định khi chạy AI nội bộ.', 0, 1000),
                'finished_at' => now(),
            ]);
    }

    private function readVersionText(DocumentVersion $version): ?string
    {
        $disk = Storage::disk('local');
        if ($version->markdown_path && $disk->exists($version->markdown_path)) {
            return (string) ($disk->get($version->markdown_path) ?? '');
        }
        if ($version->storage_path && $disk->exists($version->storage_path)) {
            $raw = (string) ($disk->get($version->storage_path) ?? '');
            if (mb_check_encoding($raw, 'UTF-8') && ! str_contains($raw, "\0")) {
                return $raw;
            }
        }

        return null;
    }

    /**
     * Invoke local offline Python model via proc_open without shell interpolation.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function invokeLocalPython(array $payload): ?array
    {
        $python = (string) config('documents.documents.ai_python_binary', 'python');
        $script = (string) config('documents.documents.ai_script_path', base_path('AI/Documents/infer.py'));
        $timeout = (int) config('documents.documents.ai_timeout_seconds', 30);

        if (! is_file($script)) {
            return ['error' => 'Chưa tìm thấy entrypoint AI nội bộ: '.$script];
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $env = array_merge($_ENV, ['PYTHONUTF8' => '1', 'PYTHONIOENCODING' => 'utf-8']);
        $process = @proc_open([$python, $script], $descriptors, $pipes, dirname($script), $env);
        if (! is_resource($process)) {
            return ['error' => 'Không khởi chạy được tiến trình Python nội bộ.'];
        }

        fwrite($pipes[0], json_encode($payload, JSON_UNESCAPED_UNICODE));
        fclose($pipes[0]);

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $deadline = microtime(true) + max(5, $timeout);

        while (true) {
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            $status = proc_get_status($process);
            if (! $status['running']) {
                break;
            }
            if (microtime(true) >= $deadline) {
                proc_terminate($process, 9);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);

                return ['error' => 'Quá thời gian chờ suy luận AI nội bộ (timeout).'];
            }
            usleep(20000);
        }

        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            return ['error' => 'AI nội bộ trả lỗi (exit '.$exitCode.'): '.trim($stderr ?: $stdout)];
        }

        $decoded = json_decode($stdout, true);
        if (! is_array($decoded)) {
            return ['error' => 'Đầu ra JSON từ AI nội bộ không hợp lệ.'];
        }

        return $decoded;
    }
}
