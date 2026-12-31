<?php

require __DIR__.'/discuss_fixture.php';

config(['discuss.ai.engine' => 'baseline']);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Discuss\Jobs\AnalyzeSnapshot;
use Modules\Discuss\Models\AiActionDraft;
use Modules\Discuss\Models\AiJob;
use Modules\Discuss\Services\AiAssistant;
use Modules\Discuss\Services\ThreadAnalyzer;

$base = '/modules/discuss';
$api = "$base/api";
$channel = api('a', 'POST', "$api/channels", ['name' => 'Báo cáo', 'visibility' => 'private'], 201)['channel']['id'];
$path = "$api/channels/$channel";
api('a', 'POST', "$path/members", ['email' => 'b@example.test']);
$send = function (string $who, string $body, ?int $parent = null) use ($path) {
    return api($who, 'POST', "$path/messages", [
        'body' => $body, 'reply_to_id' => $parent, 'client_req_id' => (string) Str::uuid(),
    ], 201)['message']['id'];
};
$rootId = $send('a', 'Nhờ nhóm gửi bản thảo trước 16h ngày mai.');
$otherId = $send('a', 'Chốt nội dung ngoài luồng.');
$replyId = $send('b', 'Mình nhận gửi bản thảo.', $rootId);
$ai = "$base/ai/$channel";
$url = "$ai?thread=$rootId";
$assistant = app(AiAssistant::class);
html('d', 'GET', $url, [], 404);
html('d', 'POST', $url, [], 404);
api('a', 'GET', "$ai?thread=-1", [], 422);
html('a', 'GET', "$ai?thread=99999", [], 404);
$page = html('a', 'GET', $url);
check(str_contains($page, 'Nhờ nhóm') && str_contains($page, 'Mình nhận') && ! str_contains($page, 'ngoài luồng'), 'only chosen parent and direct replies appear');
html('a', 'POST', $url, [], 302);
html('a', 'POST', $url, [], 302);
check(AiJob::count() === 2 && AiActionDraft::count() === 1, 'duplicate thread request creates two tasks once');
$summary = AiJob::where('task_code', 'DSC-AI-01')->firstOrFail();
$actions = AiJob::where('task_code', 'DSC-AI-02')->firstOrFail();
foreach ([$summary, $actions] as $job) {
    $result = $job->output_payload;
    check($job->thread_root_id === $rootId && $result['input_snapshot'] === $job->input_snapshot_hash
        && $result['model_version'] === ThreadAnalyzer::VERSION && $result['schema_version'] === 2
        && ! empty($result['cutoff']) && $result['confidence'] === null, 'trace without fabricated confidence '.$job->task_code->value);
}
check(collect($summary->output_payload['items'])->pluck('message_ids')->flatten()->diff([$rootId, $replyId])->isEmpty(), 'citations stay inside thread');
$draft = AiActionDraft::firstOrFail();
check($draft->owner_id === $users['b']->id && $draft->source_message_ids === [$rootId, $replyId]
    && $draft->due_at->format('H:i') === '16:00', 'explicit acceptance preserves deadline and evidence');
$review = ['job' => $actions->id, 'draft' => $draft->id, 'decision' => 'accepted', 'thread' => $rootId];
html('a', 'POST', "$ai/review", array_diff_key($review, ['thread' => true]), 409);
html('b', 'POST', "$ai/review", $review, 404);
html('a', 'POST', "$ai/review", $review, 302);
html('a', 'POST', "$ai/review", $review, 409);
check($draft->refresh()->decision_status->value === 'accepted' && DB::table('dsc_messages')->count() === 3, 'review does not post a message');
check(! str_contains(html('b', 'GET', $url), 'Đã chấp nhận'), 'other members do not see private decisions');
$send('a', 'Không liên quan đến tóm tắt.');
check(str_contains(html('a', 'GET', $url), 'Đã chấp nhận'), 'unrelated messages do not invalidate a thread');
$change = $send('a', 'Dời hạn sang 5 giờ chiều mai.', $rootId);
check(! str_contains(html('a', 'GET', $url), 'Đã chấp nhận'), 'new reply hides outdated result');
html('a', 'POST', "$ai/review", ['job' => $summary->id, 'decision' => 'accepted', 'thread' => $rootId], 409);
html('a', 'POST', $url, [], 302);
check($summary->refresh()->status->value === 'expired', 'previous result expires on recompute');
$newDraft = AiActionDraft::latest('id')->firstOrFail();
check($newDraft->due_at->format('H:i') === '17:00' && $newDraft->source_message_ids === [$rootId, $replyId, $change], 'time change has Vietnam local time and all citations');
$send('b', 'Hủy gửi bản thảo.', $rootId);
html('a', 'POST', $url, [], 302);
$cancelled = AiActionDraft::latest('id')->firstOrFail();
check($cancelled->detected_status->value === 'cancelled' && $cancelled->due_at === null, 'cancellation clears due date');
api('a', 'POST', "$api/messages/$rootId/retract", ['reason' => 'Đã chốt lại', 'edit_version' => 1]);
html('a', 'GET', $url, [], 404);
html('a', 'POST', $url, [], 404);
check(! str_contains(html('a', 'GET', $ai), 'Nhờ nhóm gửi'), 'channel snapshot excludes retracted message');
$dm = api('a', 'POST', "$api/direct", ['user_id' => $users['b']->id], 200)['channel']['id'];
html('a', 'GET', "$base/ai/$dm", [], 404);
html('a', 'POST', "$base/ai/$dm", [], 404);
$question = $send('a', 'Mình sẽ làm gì?');
html('a', 'POST', "$ai?thread=$question", [], 302);
$none = AiJob::where('thread_root_id', $question)->where('task_code', 'DSC-AI-02')->firstOrFail();
check($none->status->value === 'abstained' && ! $none->actionDrafts()->exists(), 'question alone creates no action');

Queue::fake();
html('b', 'POST', "$ai?thread=$otherId", [], 302);
$queued = AiJob::where('requested_by', $users['b']->id)->where('status', 'queued')->get();
check($queued->count() === 2, 'two worker tasks pending');
api('a', 'DELETE', "$path/members/".$users['b']->id);
foreach ($queued as $job) {
    $assistant->process($job->id);
    check($job->refresh()->status->value === 'expired' && ! $job->output_payload, 'worker rechecks revoked membership');
}
html('a', 'POST', "$ai?thread=$otherId", [], 302);
$failed = AiJob::where('status', 'queued')->firstOrFail();
(new AnalyzeSnapshot($failed->id))->failed(new RuntimeException('INTERNAL-ONLY'));
check(! str_contains(html('a', 'GET', "$ai?thread=$otherId"), 'INTERNAL-ONLY'), 'worker error detail stays private');
html('a', 'POST', "$ai?thread=$otherId", [], 302);
$assistant->process($failed->id);
$assistant->process($failed->id);
check($failed->refresh()->status->value !== 'failed' && AiJob::where('idempotency_key', $failed->idempotency_key)->count() === 1, 'failed job can be retried without duplicate');
echo "PASS $n\n";
