<?php

namespace Modules\Discuss\Services;

use Modules\Discuss\Enums\AiTaskCode;

/**
 * Invokes the offline self-trained Python models for Discuss AI (DSC-AI-01 & DSC-AI-02)
 * via proc_open array arguments (no shell interpolation, strict timeout, zero network).
 */
final class DiscussAiRunner
{
    public function isConfigured(): bool
    {
        $script = (string) config('discuss.ai.script_path', base_path('AI/Discuss/infer.py'));

        return is_file($script);
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    public function run(array $source, AiTaskCode $task, ?string $cutoff = null): array
    {
        $python = (string) config('discuss.ai.python_binary', 'python');
        $script = (string) config('discuss.ai.script_path', base_path('AI/Discuss/infer.py'));
        $timeout = (int) config('discuss.ai.timeout_seconds', 30);

        if (! is_file($script)) {
            return ['error' => 'Chưa tìm thấy entrypoint AI nội bộ Discuss.'];
        }

        $messages = [];
        foreach (($source['messages'] ?? []) as $m) {
            $messages[] = [
                'id' => (int) $m->id,
                'author_id' => (int) $m->author_id,
                'body' => (string) $m->body,
                'sent_at' => (string) ($m->sent_at ?? ''),
                'reply_to_id' => $m->reply_to_id !== null ? (int) $m->reply_to_id : null,
                'mention_ids' => [],
                'status' => 'sent',
            ];
        }

        $payload = [
            'task_code' => $task->value,
            'input_snapshot' => (string) ($source['hash'] ?? ''),
            'cutoff' => $cutoff ?? now()->toIso8601String(),
            'active_member_ids' => array_values(array_map('intval', $source['active'] ?? [])),
            'messages' => $messages,
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $env = array_merge($_ENV, ['PYTHONUTF8' => '1', 'PYTHONIOENCODING' => 'utf-8']);
        $process = @proc_open([$python, $script], $descriptors, $pipes, dirname($script), $env);
        if (! is_resource($process)) {
            return ['error' => 'Không khởi chạy được tiến trình Python AI nội bộ Discuss.'];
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

                return ['error' => 'Quá thời gian chờ mô hình AI nội bộ Discuss (timeout).'];
            }
            usleep(20000);
        }

        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            return ['error' => 'Mô hình AI nội bộ Discuss trả lỗi (exit '.$exitCode.').'];
        }

        $decoded = json_decode($stdout, true);
        if (! is_array($decoded)) {
            return ['error' => 'Đầu ra JSON từ mô hình AI Discuss không hợp lệ.'];
        }

        return $decoded;
    }
}
