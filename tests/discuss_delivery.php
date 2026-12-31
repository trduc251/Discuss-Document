<?php

// Run against a disposable ERP installation containing this checkout's Discuss module.
require __DIR__.'/discuss_fixture.php';

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Discuss\Contracts\DiscussUnitResolver;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\Message;
use Modules\Discuss\Services\ChannelAccessService;
use Modules\Discuss\Services\MessageService;

$base = '/modules/discuss';
$api = $base.'/api';
$map = new class implements DiscussUnitResolver
{
    public array $units = [];

    public function resolveUnitKey(int $userId): ?string
    {
        return $this->units[$userId] ?? 'U1';
    }
};
app()->instance(DiscussUnitResolver::class, $map);
$map->units[$users['d']->id] = 'U2';
html('a', 'POST', "$base/channels", ['name' => 'Nhóm U1'], 302);
$ch = Channel::firstOrFail();
$id = (int) $ch->id;
$path = "$api/channels/$id";
check($ch->unit_key === 'U1', 'legacy create records current unit');
api('a', 'POST', "$base/members", ['channel' => $id, 'email' => 'd@example.test'], 422);
html('a', 'POST', "$base/members", ['channel' => $id, 'email' => 'b@example.test'], 302);
$uid = $users['b']->id;
$req = ['body' => 'ĐỀ XUẤT bản thử nghiệm', 'mention' => $uid, 'client_req_id' => (string) Str::uuid()];
$first = api('a', 'POST', "$path/messages", $req, 201)['message'];
$mid = $first['id'];
$retry = api('a', 'POST', "$path/messages", $req);
check($retry['duplicate'] && $retry['message']['id'] === $mid, 'same request returns original message');
api('a', 'POST', "$path/messages", array_diff_key($req, ['mention' => 1]), 409);
$upload = ['channel' => $id, 'body' => 'Tệp đính kèm', 'request_id' => (string) Str::uuid(), 'reply' => $mid];
$file = fn ($text) => ['attachment' => UploadedFile::fake()->createWithContent('note.txt', $text)];
html('a', 'POST', "$base/messages", $upload, 302, $file('original'));
html('a', 'POST', "$base/messages", $upload, 409, $file('changed'));
$reply = Message::latest('id')->firstOrFail();
check($reply->has_attachments && Message::find($mid)->reply_count === 1, 'HTML send updates attachment and thread metadata exactly once');
api('a', 'POST', "$path/messages", ['body' => 'sai định dạng', 'client_req_id' => (string) Str::uuid()], 422,
    ['attachments' => [UploadedFile::fake()->createWithContent('wrong.png', 'plain text')]]);
$search = api('b', 'GET', "$api/search?q=".urlencode('đề xuất'));
check(array_column($search['results'], 'id') === [$mid], 'Vietnamese case-insensitive SQLite search');
$filtered = html('b', 'GET', "$base?channel=$id&has_attachments=1&author_id=".$users['a']->id);
check(str_contains($filtered, 'data-message-id="'.$reply->id.'"') && ! str_contains($filtered, 'data-message-id="'.$mid.'"'), 'HTML filters respect files and author');
check(! str_contains($filtered, 'id="dsc-composer-form"') && ! str_contains($filtered, 'id="poll-refresh"'), 'filtered pages never mix live messages');
$next = api('a', 'POST', "$path/messages", ['body' => 'Thông báo 2', 'mention' => $uid, 'client_req_id' => (string) Str::uuid()], 201)['message']['id'];
api('b', 'POST', "$path/read", ['last_message_id' => $mid]);
check(DB::table('dsc_notifications')->where(['message_id' => $next, 'user_id' => $uid])->whereNull('read_at')->exists(), 'partial read preserves later notification');
api('b', 'POST', "$path/read", ['last_message_id' => $next]);
check(api('b', 'POST', "$path/read", ['last_message_id' => $mid])['last_read_message_id'] === $next, 'read pointer cannot regress');
api('b', 'POST', "$path/read", ['last_message_id' => 987654], 404);

$other = api('a', 'POST', "$api/channels", ['name' => 'Khác', 'visibility' => 'private'], 201)['channel']['id'];
$foreign = api('a', 'POST', "$api/channels/$other/messages", ['body' => 'Khác', 'client_req_id' => (string) Str::uuid()], 201)['message']['id'];
api('b', 'POST', "$path/read", ['last_message_id' => $foreign], 404);
api('b', 'GET', "$path/messages?around=$foreign", [], 404);
html('b', 'GET', "$base?channel=$id&around=$foreign", [], 404);
check(count(api('b', 'GET', "$path/messages?around=$mid&limit=1")['messages']) === 1, 'around respects limit one');

$batch = [];
for ($i = 1; $i <= 55; $i++) {
    $batch[] = [
        'channel_id' => $id, 'author_id' => $users['a']->id, 'body' => "Nội dung $i",
        'code' => bin2hex(random_bytes(16)), 'client_req_id' => (string) Str::uuid(),
        'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ];
}
DB::table('dsc_messages')->insert($batch);
$firstPage = api('b', 'GET', "$path/sync?after_id=$next&revision_cursor=0");
check(count($firstPage['messages']) === 50 && $firstPage['has_more'], 'sync reports backlog');
$after = $firstPage['messages'][49]['id'];
$lastPage = api('b', 'GET', "$path/sync?after_id=$after&revision_cursor=0");
check(count($lastPage['messages']) === 5 && ! $lastPage['has_more'], 'remaining messages arrive once');
$lastId = $lastPage['messages'][4]['id'];
$old = html('b', 'GET', "$base?channel=$id&around=$mid");
check(str_contains($old, 'data-message-id="'.$mid.'"') && ! str_contains($old, 'data-message-id="'.$lastId.'"'), 'deep link resolves beyond newest 40 messages');
$rows = $ch->messages()->with(['attachments', 'replyTo'])->latest('id')->limit(50)->get();
$service = app(MessageService::class);
$measure = function ($rows) use ($service, $ch, $uid) {
    DB::flushQueryLog();
    DB::enableQueryLog();
    $result = $service->formatCollection($ch, $rows, $uid);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();
    check(count($result) === $rows->count() && ! $result[0]['can_retract'], 'batch preserves member permissions');

    return $queries;
};
$one = $measure($rows->take(1));
$many = $measure($rows);
check($one === $many && $many <= 6, "format queries 1 message = $one, 50 messages = $many");

$stamped = now()->startOfSecond();
$ids = $ch->messages()->where('id', '>', $next)->orderBy('id')->pluck('id');
DB::table('dsc_message_revisions')->insert($ids->map(fn ($messageId) => [
    'message_id' => $messageId, 'edit_version' => 1, 'body_snapshot' => 'Cũ',
    'action' => 'edit', 'acted_by' => $users['a']->id, 'created_at' => $stamped,
])->all());
DB::table('dsc_messages')->whereIn('id', $ids)->update(['updated_at' => $stamped, 'edit_version' => 2, 'status' => 'edited']);
$edits = api('b', 'GET', "$path/sync?after_id=$lastId&revision_cursor=0");
$cursor = $edits['revision_cursor'];
$rest = api('b', 'GET', "$path/sync?after_id=$lastId&revision_cursor=$cursor");
check($edits['has_more'] && ! $rest['has_more'] && array_column([...$edits['updated_messages'], ...$rest['updated_messages']], 'id') === $ids->all(), '55 same-second edits delivered in two disjoint batches');
html('a', 'POST', "$base/revise", ['channel' => $id, 'message' => $mid, 'revision' => 1, 'retract' => 1], 302);
$revision = api('b', 'GET', "$path/sync?after_id=$lastId&revision_cursor=".$rest['revision_cursor']);
check($revision['retracted_ids'] === [$mid] && $revision['updated_messages'][0]['body'] === '', 'legacy retract syncs with masked content');
check(! DB::table('dsc_message_mentions')->where('message_id', $mid)->exists(), 'legacy retract removes mentions');

$map->units[$uid] = 'U2';
check(! app(ChannelAccessService::class)->isActiveMember($ch, $uid), 'moving unit invalidates old membership');
foreach (['', '/messages', '/files', '/sync', '/members'] as $suffix) {
    api('b', 'GET', $path.$suffix, [], 404);
}
api('b', 'POST', "$path/messages", ['body' => 'blocked', 'client_req_id' => (string) Str::uuid()], 404);
html('b', 'GET', "$base?channel=$id", [], 404);
html('b', 'GET', "$base/ai/$id", [], 404);
check(api('b', 'GET', "$api/search?q=".urlencode('Nội dung'))['results'] === [], 'unit changes remove search results');
check(api('b', 'GET', "$api/state")['channels']['private'] === [], 'old channels disappear from sidebar');
$migration = require $root.'/Modules/Discuss/Database/Migrations/2026_12_31_000002_discuss_delivery_and_thread_scope.php';
$migration->down();
check(! Schema::hasColumn('dsc_messages', 'request_fingerprint') && ! Schema::hasColumn('dsc_ai_jobs', 'thread_root_id'), 'rollback removes only new schema');
DB::table('dsc_messages')->where('id', $reply->id)->update(['has_attachments' => false]);
$migration->up();
check(Schema::hasIndex('dsc_messages', 'idx_dsc_msg_channel_cursor') && $reply->refresh()->has_attachments, 'migration restores indexes and backfills legacy flag');
echo "PASS $n\n";
