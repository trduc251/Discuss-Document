<?php

// php tests/ai_demo.php <ERP root>
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Discuss\Jobs\AnalyzeSnapshot as AnalyzeChannel;
use Modules\Discuss\Models\AiActionDraft;
use Modules\Discuss\Models\AiJob as ChannelJob;
use Modules\Discuss\Services\AiAssistant as ChannelAssistant;
use Modules\Discuss\Services\ThreadAnalyzer;
use Modules\Documents\Jobs\AnalyzeSnapshot as AnalyzeFile;
use Modules\Documents\Models\AiJob as FileJob;
use Modules\Documents\Models\AiSuggestion;
use Modules\Documents\Services\AiAssistant as FileAssistant;
use Modules\Documents\Services\DocumentAnalyzer;

require __DIR__.'/http_fixture.php';

config(['discuss.ai.engine' => 'baseline']);

$d = '/modules/discuss';
$f = '/modules/documents';
foreach ([$d, $f] as $page) {
    hit(null, "$page/ai/demo", null, 302);
    hit('c', "$page/ai/demo", null, 403);
    check(str_contains(hit('a', $page), "$page/ai/demo"), 'workspace demo entry');
    hit('a', "$page/ai/demo", ['text' => str_repeat('x', 16001)], 'invalid');
}
$html = hit('a', "$d/ai/demo");
check(str_contains($html, 'DSC-AI-01') && str_contains($html, 'DSC-AI-02')
    && str_contains($html, 'Hạn 16:00 '.now()->addDay()->format('d/m/Y')) && str_contains($html, 'href="#s3"'), 'chat sample with evidence');
check(str_contains(hit('a', "$d/ai/demo?sample=open"), 'Chưa tìm thấy'), 'negation is not a commitment');
check(str_contains(hit('a', "$d/ai/demo?sample=progress"), 'Đã hủy'), 'progress sample');
foreach (['contract' => '8400000 VND', 'purchase' => '650000 VND', 'minutes' => 'An · Chi'] as $example => $value) {
    check(str_contains(hit('a', "$f/ai/demo?sample=$example"), $value), 'switch samples and recompute');
}
$html = hit('a', "$d/ai/demo", ['text' => "Hà: Mình sẽ làm gì?\nHà: <script>bad()</script>"]);
check(! str_contains($html, '<script>bad()') && str_contains($html, 'Chưa tìm thấy'), 'escape user text and abstain on questions');
$html = hit('a', "$f/ai/demo");
check(str_contains($html, 'DOC-AI-01') && str_contains($html, 'DOC-AI-02')
    && str_contains($html, '1250000 VND') && str_contains($html, '2026-12-28'), 'invoice sample normalized');
$html = hit('a', "$f/ai/demo", ['text' => "HỢP ĐỒNG\r\nBên A: Mây\r\nNgày ký: 31/02/2026\r\nBên B: Gió"]);
check(str_contains($html, 'Ngày cần đối chiếu') && str_contains($html, 'href="#s4"'), 'edited document, invalid date and evidence');
check(! ChannelJob::count() && ! FileJob::count() && ! DB::table('dsc_channels')->count()
    && ! DB::table('doc_documents')->count(), 'samples do not write business records');

$analyzer = new DocumentAnalyzer;
$unknown = $analyzer->analyze("BIÊN BẢN\nHÓA ĐƠN\nNgười bán: Mây\nTổng thanh toán: 100 đ", [], false);
check(isset($unknown['reason']), 'ambiguous type');
$minutes = $analyzer->analyze("BIÊN BẢN\nTham dự: An\nTham dự: Tú\nSố: 4\nSố: 5", [], true);
check($minutes['fields']['attendees']['value'] === ['An', 'Tú'] && ! isset($minutes['fields']['number']), 'repeated and conflicting fields');
$order = $analyzer->analyze("ĐƠN MUA HÀNG\nNhà cung cấp: An", [5 => 'Đơn đặt hàng', 7 => 'Đơn mua hàng'], false);
check($order['type'] === 'purchase' && $order['folder_id'] === null && count($order['candidates']) === 2, 'ambiguous destination');
$sample = app(ChannelAssistant::class)->sample("Tú: Mình sẽ gửi báo cáo ngày mai lúc 14h.\nAn: Dời hạn đến 17:30 ngày 30/12/2026.\nTú: Hủy gửi báo cáo.");
$messages = $sample['messages'];
$messages[1]->reply_to_id = 1;
$messages[2]->reply_to_id = 2;
$thread = new ThreadAnalyzer;
$changes = $thread->actions(array_slice($messages, 0, 2), [1]);
check(count($changes) === 1 && $changes[0]['due_at'] === '2026-12-30 17:30:00' && $changes[0]['owner_id'] === 1, 'update date via replies');
$changes = $thread->actions($messages, [1]);
check($changes[0]['detected_status'] === 'cancelled' && $changes[0]['due_at'] === null
    && $changes[0]['source_message_ids'] === [1, 2, 3], 'cancelled action and all sources');

hit('a', "$d/channels", ['name' => 'Phòng thử nghiệm'], 302);
$channel = ['channel' => 1];
$send = fn ($body) => hit('a', "$d/messages", $channel + ['request_id' => (string) Str::uuid(), 'body' => $body], 302);
$send('Chốt họp nhóm vào thứ Sáu.');
$send('Mình sẽ gửi báo cáo trước 16h ngày mai.');
$send('Nhờ cả nhóm đọc tài liệu.');
check(str_contains(hit('a', "$d?channel=1"), "$d/ai/1"), 'channel entry');
hit('b', "$d/ai/1", null, 404);
hit('b', "$d/ai/1", [], 404);
hit('a', "$d/ai/1");
hit('a', "$d/ai/1", [], 302);
hit('a', "$d/ai/1", [], 302);
check(ChannelJob::count() === 2 && AiActionDraft::count() === 2, 'idempotent channel jobs');
$draft = AiActionDraft::firstOrFail();
check($draft->owner_id === $users['a']->id && AiActionDraft::orderByDesc('id')->first()->owner_id === null, 'only self-commitments infer owner');
check(str_contains(hit('a', "$d/ai/1"), 'Chấp nhận'), 'render draft review');
$review = ['job' => $draft->ai_job_id, 'draft' => $draft->id, 'decision' => 'accepted'];
hit('a', "$d/ai/1/review", $review, 302);
hit('a', "$d/ai/1/review", $review, 409);
check($draft->refresh()->decision_status->value === 'accepted' && DB::table('dsc_messages')->count() === 3, 'user review, no send');
$summary = ChannelJob::where('task_code', 'DSC-AI-01')->firstOrFail();
hit('a', "$d/ai/1/review", ['job' => $summary->id, 'decision' => 'rejected'], 302);
check(str_contains(hit('a', "$d/ai/1"), 'Đã từ chối'), 'summary decision');
hit('a', "$d/revise", $channel + ['message' => 1, 'revision' => 1, 'body' => 'Đổi lịch họp.'], 302);
check(! str_contains(hit('a', "$d/ai/1"), 'Chốt họp nhóm'), 'stale summary hidden');
$review['draft'] = 2;
hit('a', "$d/ai/1/review", $review, 409);

hit('a', "$f/folders", ['name' => 'Kho tạm'], 302);
hit('a', "$f/folders", ['name' => 'Hóa đơn 2026'], 302);
$invoice = "HÓA ĐƠN\nSố: HD-01\nNgày lập: 18/12/2026\nTổng cộng: 500.000 đ";
hit('a', "$f/upload", ['folder' => 1, 'title' => 'Chi phí', 'request_id' => (string) Str::uuid()], 302, ['file' => fileData($invoice)]);
hit('a', "$f/access", ['document' => 1, 'email' => 'b@example.test'], 302);
check(str_contains(hit('a', "$f?document=1"), "$f/ai/1"), 'document entry');
hit('b', "$f/ai/1", null, 404);
hit('b', "$f/ai/1", [], 404);
hit('a', "$f/ai/1", [], 302);
hit('a', "$f/ai/1", [], 302);
check(FileJob::count() === 2 && AiSuggestion::count() === 2, 'idempotent document jobs');
$proposal = AiSuggestion::where('suggestion_type', 'classify_folder')->firstOrFail();
check($proposal->suggested_folder_id === 2 && str_contains(hit('a', "$f/ai/1"), '500000 VND'), 'folder and typed fields');
$decision = ['job' => $proposal->ai_job_id, 'decision' => 'accepted'];
hit('a', "$f/ai/1/review", $decision, 302);
hit('a', "$f/ai/1/review", $decision, 409);
check(DB::table('doc_documents')->find(1)->folder_id === 1 && ! DB::table('doc_metadata_values')->count()
    && DB::table('doc_audit_logs')->where('action', 'ai_review')->exists(), 'review audited without moving or writing metadata');
$metadata = AiSuggestion::where('suggestion_type', 'extract_metadata')->firstOrFail();
$span = $metadata->payload_json['fields']['total']['sources'][0];
check(mb_substr(explode("\n", $invoice)[$span['line']-1], $span['start'], $span['end']-$span['start']) === '500.000 đ', 'source offsets');
hit('a', "$f/upload", ['document' => 1, 'request_id' => (string) Str::uuid(), 'note' => 'Bản mới'], 302, ['file' => fileData('Chưa biết loại')]);
hit('a', "$f/ai/1/review", ['job' => $metadata->ai_job_id, 'decision' => 'accepted'], 409);
check(! str_contains(hit('a', "$f/ai/1"), '500000 VND'), 'stale metadata hidden');
hit('a', "$f/ai/1", [], 302);
check(FileJob::where('status', 'abstained')->count() === 2 && AiSuggestion::count() === 2, 'unknown document has no proposals');

Queue::fake();
hit('a', "$d/members", $channel + ['email' => 'b@example.test'], 302);
hit('b', "$d/ai/1", [], 302);
$queued = ChannelJob::where('requested_by', $users['b']->id)->get();
check($queued->count() === 2 && Queue::pushed(AnalyzeChannel::class)->count() === 2, 'two queued tasks');
hit('b', "$d/ai/1/review", $review, 404);
hit('a', "$d/members", $channel + ['remove' => $users['b']->id], 302);
foreach ($queued as $job) {
    app(ChannelAssistant::class)->process($job->id);
    check($job->refresh()->status->value === 'expired' && ! $job->output_payload, 'revoked membership expires pending job');
}
hit('b', "$d/ai/1", null, 404);
// Return to the first version with a new row_version. Change the destination before processing.
hit('a', "$f/current", ['document' => 1, 'version' => 1], 302);
hit('a', "$f/ai/1", [], 302);
$waiting = FileJob::where('status', 'queued')->get();
check($waiting->count() === 2 && Queue::pushed(AnalyzeFile::class)->count() === 2, 'deferred file analysis');
hit('a', "$f/folders", ['name' => 'Hóa đơn khác'], 302);
foreach ($waiting as $job) {
    app(FileAssistant::class)->process($job->id);
    check($job->refresh()->status->value === 'expired' && ! $job->output_payload, 'changed folder options expire pending job');
}
hit('a', "$f/ai/1", [], 302);
$failed = FileJob::where('status', 'queued')->firstOrFail();
(new AnalyzeFile($failed->id))->failed(new RuntimeException('private failure detail'));
check($failed->refresh()->status->value === 'failed' && ! str_contains(hit('a', "$f/ai/1"), 'private failure detail'), 'failure detail stays private');
hit('a', "$f/ai/1", [], 302);
check($failed->refresh()->status->value === 'queued' && Queue::pushed(AnalyzeFile::class)->count() === 5, 'retry only failed job');
app(FileAssistant::class)->process($failed->id);
app(FileAssistant::class)->process($failed->id);
check(AiSuggestion::where('ai_job_id', $failed->id)->count() === 1, 'duplicate delivery is safe');
echo "PASS $n\n";
