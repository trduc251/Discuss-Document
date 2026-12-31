<?php

namespace Modules\Discuss\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Discuss\Enums\AiTaskCode;
use Modules\Discuss\Jobs\AnalyzeSnapshot;
use Modules\Discuss\Models\AiJob;

final class AiAssistant
{
    public function sample(string $text): array
    {
        $messages = $names = [];
        $sent = now()->toDateTimeString();
        foreach (explode("\n", $text) as $line) {
            $body = trim($line);
            if ($body === '') {
                continue;
            }
            $name = 'Bạn';
            if (preg_match('/^([\p{L}\p{M} \d_.-]{1,40}):\s+(.+)$/u', $body, $match)) {
                $name = trim($match[1]);
                $body = $match[2];
            }
            $names[$name] ??= count($names) + 1;
            $messages[] = (object) ['id' => count($messages) + 1, 'author_id' => $names[$name],
                'sent_at' => $sent, 'body' => $body, 'reply_to_id' => null];
            if (count($messages) === 40) {
                break;
            }
        }

        return ['messages' => $messages, 'names' => array_flip($names), 'active' => array_values($names)];
    }

    public function snapshot(int $id, int $userId, bool $lock = false, ?int $thread = null): ?array
    {
        if (! app()->environment('local', 'testing') || ! User::find($userId)?->can('access Discuss')
            || ! (DB::table('system_modules')->where('code', 'Discuss')->value('enabled') ?? true)) {
            return null;
        }
        $channel = app(ChannelAccessService::class)->joinedChannelsQuery($userId)
            ->whereNull('archived_at')->where('status', 'active')
            ->when($lock, fn ($query) => $query->lockForUpdate())->find($id);
        if (! $channel || $channel->isDirect()) {
            return null;
        }
        $members = DB::table('dsc_channel_members')->where('channel_id', $id)
            ->where('status', 'active')->orderBy('user_id')->get(['user_id', 'role', 'joined_at']);
        $active = $members->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        if (! in_array($userId, $active, true)) {
            return null;
        }
        $columns = ['id', 'body', 'author_id', 'reply_to_id', 'sent_at', 'edit_version'];
        $eligible = DB::table('dsc_messages')->where('channel_id', $id)->whereNull('deleted_at')
            ->whereIn('status', ['sent', 'edited']);
        $root = $thread !== null ? (clone $eligible)->where('id', $thread)->first($columns) : null;
        if ($thread !== null && ! $root) {
            return null;
        }
        $messages = $eligible->when($root, fn ($q) => $q->where('reply_to_id', $thread))
            ->orderByDesc('id')->limit($root ? 39 : 40)->get($columns)->reverse()->values()->all();
        if ($root) {
            array_unshift($messages, $root);
        }
        $names = User::whereIn('id', $active)->pluck('name', 'id')->all();
        $engine = (string) config('discuss.ai.engine', 'baseline');
        $versionTag = $engine === 'model' ? 'dsc-ai-python-v1.0' : ThreadAnalyzer::VERSION;
        $hash = hash('sha256', json_encode([
            $versionTag, $id, $thread, $channel->row_version, $channel->unit_key, $members, $messages,
        ], JSON_THROW_ON_ERROR));

        return compact('messages', 'names', 'active', 'hash', 'thread') + ['title' => '# '.$channel->name];
    }

    public function revisionTrace(AiJob $job): array
    {
        return [
            'input_snapshot' => $job->input_snapshot_hash,
            'thread_root_id' => $job->thread_root_id,
            'cutoff' => $job->cutoff_at->toIso8601String(),
            'model_version' => $job->model_version,
            'schema_version' => 2,
            'confidence' => null, // LexRank and rules have no calibrated probabilities.
        ];
    }

    public function analyze(array $source, AiTaskCode $task, ?string $cutoff = null): array
    {
        if ((string) config('discuss.ai.engine', 'baseline') === 'model') {
            $runner = app(DiscussAiRunner::class);
            $res = $runner->run($source, $task, $cutoff);
            if (! empty($res['error'])) {
                return ['error' => (string) $res['error']];
            }
            if (! empty($res['abstained'])) {
                return [
                    'reason' => (string) ($res['reason'] ?? 'Không đủ căn cứ để đề xuất.'),
                    'model_version' => (string) ($res['model_version'] ?? 'dsc-ai-python-v1.0'),
                    'checkpoint_sha256' => isset($res['checkpoint_sha256']) ? (string) $res['checkpoint_sha256'] : null,
                    'confidence' => isset($res['confidence']) ? (float) $res['confidence'] : 0.0,
                    'abstained' => true,
                ];
            }
            if ($task === AiTaskCode::Summary) {
                $items = array_map(fn ($it) => [
                    'kind' => (string) ($it['kind'] ?? 'Trao đổi'),
                    'quote' => (string) ($it['quote'] ?? ''),
                    'author_id' => (int) ($it['author_id'] ?? 0),
                    'message_ids' => array_values(array_map('intval', $it['message_ids'] ?? [])),
                    'confidence' => isset($it['confidence']) ? (float) $it['confidence'] : null,
                ], $res['items'] ?? []);

                return [
                    'items' => $items,
                    'disagreements' => $res['disagreements'] ?? [],
                    'model_version' => (string) ($res['model_version'] ?? 'dsc-ai-01-softmax-salience-v1.0'),
                    'checkpoint_sha256' => isset($res['checkpoint_sha256']) ? (string) $res['checkpoint_sha256'] : null,
                    'confidence' => isset($res['confidence']) ? (float) $res['confidence'] : null,
                ];
            }

            $actions = array_map(fn ($a) => [
                'title' => (string) ($a['title'] ?? ''),
                'owner_id' => isset($a['owner_id']) && $a['owner_id'] !== null ? (int) $a['owner_id'] : null,
                'due_at' => $a['due_at'] ?? null,
                'detected_status' => (string) ($a['detected_status'] ?? 'proposed'),
                'source_message_ids' => array_values(array_map('intval', $a['source_message_ids'] ?? [])),
                'confidence' => isset($a['confidence']) ? (float) $a['confidence'] : null,
            ], $res['actions'] ?? []);

            return [
                'items' => $actions,
                'model_version' => (string) ($res['model_version'] ?? 'dsc-ai-02-structured-action-v1.0'),
                'checkpoint_sha256' => isset($res['checkpoint_sha256']) ? (string) $res['checkpoint_sha256'] : null,
                'confidence' => isset($res['confidence']) ? (float) $res['confidence'] : null,
            ];
        }

        $analyzer = new ThreadAnalyzer;
        $items = $task === AiTaskCode::Summary ? $analyzer->summarize($source['messages'])
            : $analyzer->actions($source['messages'], $source['active']);

        return $items ? ['items' => $items] : ['reason' => $task === AiTaskCode::Summary
            ? 'Chưa có nội dung đáng kể để tóm tắt.' : 'Chưa tìm thấy lời đề nghị hoặc cam kết rõ ràng.'];
    }

    private function saveProposals(AiJob $job, array $output): void
    {
        if ($job->task_code === AiTaskCode::ActionExtraction) {
            foreach ($output['items'] as $action) {
                $job->actionDrafts()->forceCreate(['channel_id' => $job->channel_id] + $action);
            }
        }
    }

    public function enqueue(int $id, int $userId, ?int $thread = null): void
    {
        DB::transaction(function () use ($id, $userId, $thread) {
            $source = $this->snapshot($id, $userId, true, $thread);
            abort_unless($source, 404);
            AiJob::where('channel_id', $id)->where('requested_by', $userId)->where('thread_root_id', $thread)
                ->where('input_snapshot_hash', '!=', $source['hash'])->whereIn('status', ['queued', 'proposed', 'abstained'])
                ->update(['status' => 'expired', 'finished_at' => now()]);
            foreach (AiTaskCode::cases() as $task) {
                $key = hash('sha256', implode('|', [$task->value, $id, $userId, $source['hash']]));
                $job = AiJob::where('idempotency_key', $key)->first();
                if ($job && ! in_array($job->status->value, ['failed', 'expired'], true)) {
                    continue;
                }
                if ($job?->status->value === 'expired' && $job->output_payload) {
                    // An exact snapshot can recur, e.g. after a new reply is retracted.
                    // Restore its existing decisions without duplicating drafts.
                    $job->forceFill(['status' => isset($job->output_payload['reason']) ? 'abstained' : 'proposed'])->save();
                    continue;
                }
                $job ??= new AiJob;
                $defaultModelVer = (string) config('discuss.ai.engine', 'baseline') === 'model'
                    ? ($task === AiTaskCode::Summary ? 'dsc-ai-01-softmax-salience-v1.0' : 'dsc-ai-02-structured-action-v1.0')
                    : ThreadAnalyzer::VERSION;
                $job->forceFill([
                    'channel_id' => $id, 'requested_by' => $userId, 'task_code' => $task,
                    'thread_root_id' => $thread, 'cutoff_at' => now(),
                    'idempotency_key' => $key, 'input_snapshot_hash' => $source['hash'],
                    'status' => 'queued', 'model_version' => $defaultModelVer,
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
            $source = $this->snapshot($job->channel_id, $job->requested_by, true, $job->thread_root_id);
            $job = AiJob::lockForUpdate()->find($jobId);
            if (! $job || $job->status->value !== 'queued') {
                return;
            }
            if (! $source || $source['hash'] !== $job->input_snapshot_hash) {
                $job->forceFill(['status' => 'expired', 'finished_at' => now()])->save();

                return;
            }
            $job->forceFill(['started_at' => now(), 'status' => 'running'])->save();
            $output = $this->analyze($source, $job->task_code, $job->cutoff_at->toIso8601String());
            if (! empty($output['error'])) {
                $job->forceFill([
                    'status' => 'failed',
                    'finished_at' => now(),
                    'error_message' => 'Không thể xử lý bằng mô hình AI nội bộ, hãy thử lại.',
                ])->save();

                return;
            }
            $trace = $this->revisionTrace($job);
            if (isset($output['model_version'])) {
                $trace['model_version'] = $output['model_version'];
            }
            if (array_key_exists('confidence', $output)) {
                $trace['confidence'] = $output['confidence'];
            }
            $output = $output + $trace;
            if (! isset($output['reason'])) {
                $this->saveProposals($job, $output);
            }
            $job->forceFill([
                'status' => isset($output['reason']) ? 'abstained' : 'proposed',
                'model_version' => (string) ($output['model_version'] ?? $job->model_version),
                'checkpoint_sha256' => isset($output['checkpoint_sha256']) ? mb_substr((string) $output['checkpoint_sha256'], 0, 64) : $job->checkpoint_sha256,
                'confidence' => isset($output['confidence']) ? max(0.0, min(1.0, (float) $output['confidence'])) : $job->confidence,
                'finished_at' => now(),
                'output_payload' => $output,
            ])->save();
        });
    }

    public function review(int $id, int $userId, array $data): void
    {
        DB::transaction(function () use ($id, $userId, $data) {
            $source = $this->snapshot($id, $userId, true, isset($data['thread']) ? (int) $data['thread'] : null);
            abort_unless($source, 404);
            $job = AiJob::where('channel_id', $id)->where('requested_by', $userId)
                ->lockForUpdate()->findOrFail($data['job']);
            abort_unless($job->thread_root_id === $source['thread'] && $job->status->value === 'proposed' && $job->input_snapshot_hash === $source['hash'], 409);
            $decision = ['decided_by' => $userId, 'decision_status' => $data['decision'],
                'decision_reason' => $data['reason'] ?? null, 'decided_at' => now()->toDateTimeString()];
            if ($job->task_code === AiTaskCode::Summary) {
                abort_if(isset($job->output_payload['decision_status']) || isset($data['draft']), 409);
                $job->forceFill(['output_payload' => $job->output_payload + $decision])->save();
            } else {
                $proposal = $job->actionDrafts()->lockForUpdate()->findOrFail($data['draft'] ?? 0);
                abort_unless($proposal->decision_status->value === 'pending', 409);
                $proposal->forceFill($decision)->save();
            }
            DB::table('dsc_audit_logs')->insert([
                'actor_id' => $userId, 'entity_type' => 'channel', 'entity_id' => $id, 'created_at' => now(),
                'action' => 'ai_review', 'after_state' => json_encode(['job' => $job->id,
                    'proposal' => $proposal->id ?? null, 'decision' => $data['decision']], JSON_THROW_ON_ERROR),
            ]);
        });
    }
}
