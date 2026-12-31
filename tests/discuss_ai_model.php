<?php

// End-to-end test: Laravel -> AiAssistant -> AnalyzeSnapshot -> DiscussAiRunner -> offline Python AI/Discuss/infer.py
require __DIR__.'/discuss_fixture.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Discuss\Models\AiActionDraft;
use Modules\Discuss\Models\AiJob;

$script = dirname(__DIR__).'/AI/Discuss/infer.py';
config([
    'discuss.ai.engine' => 'model',
    'discuss.ai.python_binary' => 'python',
    'discuss.ai.script_path' => $script,
    'discuss.ai.timeout_seconds' => 20,
]);

$base = '/modules/discuss';
$api = "$base/api";
$channel = api('a', 'POST', "$api/channels", ['name' => 'Offline AI Test', 'visibility' => 'private'], 201)['channel']['id'];
$path = "$api/channels/$channel";
api('a', 'POST', "$path/members", ['email' => 'b@example.test']);

$send = function (string $who, string $body, ?int $parent = null) use ($path) {
    return api($who, 'POST', "$path/messages", [
        'body' => $body, 'reply_to_id' => $parent, 'client_req_id' => (string) Str::uuid(),
    ], 201)['message']['id'];
};

$root = $send('a', 'Nhờ nhóm gửi báo cáo tuần trước 16h ngày mai.');
$reply = $send('b', 'Mình nhận gửi báo cáo tuần nhé.', $root);
$dec = $send('a', 'Chốt phương án báo cáo theo mẫu mới vào thứ Sáu.', $root);

// 1. Run offline Python model through HTTP -> Queue (sync) -> DiscussAiRunner
$aiUrl = "$base/ai/$channel?thread=$root";
html('a', 'POST', $aiUrl, [], 302);

$summary = AiJob::where('task_code', 'DSC-AI-01')->firstOrFail();
$action = AiJob::where('task_code', 'DSC-AI-02')->firstOrFail();

check($summary->status->value === 'proposed', 'DSC-AI-01 model returned proposed');
check($summary->model_version === 'dsc-ai-01-softmax-salience-v1.0', 'DSC-AI-01 model_version tracked');
check(strlen((string) $summary->checkpoint_sha256) === 64, 'DSC-AI-01 checkpoint_sha256 persisted');
check($summary->confidence !== null && (float) $summary->confidence > 0.4, 'DSC-AI-01 calibrated confidence stored');
check(collect($summary->output_payload['items'] ?? [])->pluck('message_ids')->flatten()->contains($dec), 'DSC-AI-01 cites decision message');

check($action->status->value === 'proposed', 'DSC-AI-02 model returned proposed');
check($action->model_version === 'dsc-ai-02-structured-action-v1.0', 'DSC-AI-02 model_version tracked');
check(strlen((string) $action->checkpoint_sha256) === 64, 'DSC-AI-02 checkpoint_sha256 persisted');

$draft = AiActionDraft::where('ai_job_id', $action->id)->firstOrFail();
check($draft->owner_id === $users['b']->id && $draft->detected_status->value === 'agreed', 'DSC-AI-02 attributed owner and agreed status');
check($draft->due_at !== null && $draft->due_at->format('H:i') === '16:00', 'DSC-AI-02 normalized relative due date');

// 2. Accept draft with human review & verify idempotency/conflict
$review = ['job' => $action->id, 'draft' => $draft->id, 'decision' => 'accepted', 'thread' => $root];
html('a', 'POST', "$base/ai/$channel/review", $review, 302);
html('a', 'POST', "$base/ai/$channel/review", $review, 409);
check($draft->refresh()->decision_status->value === 'accepted', 'model action draft accepted cleanly');

// 3. Question/negation thread abstains
$qRoot = $send('a', 'Mình sẽ làm gì ở phần giao diện vậy?');
html('a', 'POST', "$base/ai/$channel?thread=$qRoot", [], 302);
$qAction = AiJob::where('thread_root_id', $qRoot)->where('task_code', 'DSC-AI-02')->firstOrFail();
check($qAction->status->value === 'abstained', 'DSC-AI-02 abstains on question');

// 4. Model-down failure handled safely without leaking internal paths
config(['discuss.ai.script_path' => __DIR__.'/missing_secret_path/infer.py']);
$fRoot = $send('a', 'Chốt lịch demo sản phẩm vào ngày mai.');
html('a', 'POST', "$base/ai/$channel?thread=$fRoot", [], 302);
$failed = AiJob::where('thread_root_id', $fRoot)->where('task_code', 'DSC-AI-01')->firstOrFail();
check($failed->status->value === 'failed', 'model-down sets failed status');
check(! str_contains((string) $failed->error_message, 'missing_secret_path'), 'internal path never leaked in error_message');

echo "PASS $n\n";
