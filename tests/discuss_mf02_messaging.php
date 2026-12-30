<?php

// php tests/discuss_mf02_messaging.php <ERP root>
require __DIR__.'/discuss_fixture.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Modules\Discuss\Events\MessageCreated;

$base = '/modules/discuss/api';

$chRes = api('a', 'POST', $base.'/channels', [
    'name' => 'Kênh Realtime',
    'visibility' => 'private',
    'member_ids' => [$users['b']->id, $users['d']->id],
], 201);
$chId = (int) $chRes['channel']['id'];

// 1. Send message + idempotency + signal-only broadcast event
$capturedEvents = [];
Event::listen(MessageCreated::class, function (MessageCreated $e) use (&$capturedEvents): void {
    $capturedEvents[] = $e;
});
$reqId = (string) Str::uuid();
$m1 = api('a', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Xin chào đội ngũ!',
    'client_req_id' => $reqId,
], 201);
$m1Id = (int) $m1['message']['id'];
check($m1['duplicate'] === false, 'first send is not duplicate');

$matchedEvent = collect($capturedEvents)->first(function (MessageCreated $e) use ($chId, $m1Id) {
    $payload = $e->broadcastWith();

    return $e->channelId === $chId
        && $e->messageId === $m1Id
        && ! array_key_exists('body', $payload)
        && ! array_key_exists('author_name', $payload);
});
check($matchedEvent !== null, 'MessageCreated event carries signal-only payload without body');

// Repeat exact same client_req_id x2 -> 200 duplicate=true, still 1 DB row
$m1Dup1 = api('a', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Xin chào đội ngũ!',
    'client_req_id' => $reqId,
], 200);
$m1Dup2 = api('a', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Xin chào đội ngũ!',
    'client_req_id' => $reqId,
], 200);
check($m1Dup1['duplicate'] === true && $m1Dup2['duplicate'] === true && (int) $m1Dup1['message']['id'] === $m1Id, 'retry with same client_req_id returns original');
check(DB::table('dsc_messages')->where('channel_id', $chId)->count() === 1, 'no duplicate message rows created on retry');

// Same client_req_id with different body -> 409
api('a', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Nội dung khác',
    'client_req_id' => $reqId,
], 409);

// 2. Thread reply increments reply_count & syncs between User A and User B
$r1 = api('b', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Chào bạn A!',
    'client_req_id' => (string) Str::uuid(),
    'reply_to_id' => $m1Id,
], 201);
$r1Id = (int) $r1['message']['id'];
$thread = api('a', 'GET', $base."/channels/{$chId}/messages/{$m1Id}/thread", [], 200);
check((int) $thread['parent']['reply_count'] === 1 && count($thread['replies']) === 1 && (int) $thread['replies'][0]['id'] === $r1Id, 'thread reply loaded and reply_count incremented');

// 3. Typing indicator
api('b', 'POST', $base."/channels/{$chId}/typing", [], 200);
$syncA = api('a', 'GET', $base."/channels/{$chId}/sync?after_id={$m1Id}&since_version=1", [], 200);
check(collect($syncA['messages'])->contains('id', $r1Id), 'sync delivers reply from b to a');
check(collect($syncA['typing_users'])->contains('user_id', $users['b']->id), 'sync reports b as typing to a');
$syncB = api('b', 'GET', $base."/channels/{$chId}/sync?after_id={$m1Id}", [], 200);
check(! collect($syncB['typing_users'])->contains('user_id', $users['b']->id), 'typing indicator excludes self');

// 4. Unread message counts via last_read_message_id
api('d', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Tin số 3 từ d',
    'client_req_id' => (string) Str::uuid(),
], 201);
$stateA = api('a', 'GET', $base.'/state', [], 200);
$chEntry = collect($stateA['channels']['private'])->firstWhere('id', $chId);
check($chEntry !== null && $chEntry['unread_messages'] === 2, 'unread message count tracks messages after last_read_message_id');

api('a', 'POST', $base."/channels/{$chId}/read", [], 200);
$stateAAfter = api('a', 'GET', $base.'/state', [], 200);
$chEntryAfter = collect($stateAAfter['channels']['private'])->firstWhere('id', $chId);
check($chEntryAfter['unread_messages'] === 0, 'markRead clears unread_messages count');

// 5. History pagination (before / around)
for ($i = 1; $i <= 5; $i++) {
    api('a', 'POST', $base."/channels/{$chId}/messages", [
        'body' => "Lịch sử #{$i}",
        'client_req_id' => (string) Str::uuid(),
    ], 201);
}
$page1 = api('b', 'GET', $base."/channels/{$chId}/messages?limit=3", [], 200);
check(count($page1['messages']) === 3 && $page1['has_more_before'] === true, 'latest page limits to 3 and flags has_more_before');
$oldestOnPage = (int) $page1['messages'][0]['id'];
$page2 = api('b', 'GET', $base."/channels/{$chId}/messages?before={$oldestOnPage}&limit=3", [], 200);
check(count($page2['messages']) === 3 && (int) $page2['messages'][2]['id'] < $oldestOnPage, 'before cursor loads older history without overlap');

$around = api('b', 'GET', $base."/channels/{$chId}/messages?around={$r1Id}&limit=4", [], 200);
check(collect($around['messages'])->contains('id', $r1Id), 'around cursor centers on target message');

// 6. Removed member immediately loses sync/history access (404)
api('a', 'DELETE', $base."/channels/{$chId}/members/{$users['d']->id}", [], 200);
api('d', 'GET', $base."/channels/{$chId}/sync?after_id=0", [], 404);
api('d', 'GET', $base."/channels/{$chId}/messages", [], 404);
api('d', 'POST', $base."/channels/{$chId}/messages", ['body' => 'Hacked', 'client_req_id' => (string) Str::uuid()], 404);

echo "PASS $n\n";
