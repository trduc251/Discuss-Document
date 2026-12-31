<?php

require __DIR__.'/discuss_fixture.php';

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Services\MessageService;

$api = '/modules/discuss/api';

// 1. Create private channel as owner ('a'), invite mod ('b') and member ('d')
$chRes = api('a', 'POST', "$api/channels", [
    'name' => 'Phase13 Lab',
    'visibility' => 'private',
], 201);
$chId = (int) $chRes['channel']['id'];
$ver = (int) $chRes['channel']['row_version'];

$inv1 = api('a', 'POST', "$api/channels/{$chId}/members", ['user_id' => $users['b']->id, 'row_version' => $ver], 200);
$ver = (int) $inv1['row_version'];
$inv2 = api('a', 'POST', "$api/channels/{$chId}/members", ['user_id' => $users['d']->id, 'row_version' => $ver], 200);
$ver = (int) $inv2['row_version'];
$promote = api('a', 'POST', "$api/channels/{$chId}/members/role", ['user_id' => $users['b']->id, 'role' => 'moderator', 'row_version' => $ver], 200);
check(($promote['role'] ?? '') === 'moderator', 'moderator promoted');

// 2. Presence: state() marks owner online; member offline until heartbeat
Cache::flush();
api('a', 'GET', "$api/state", [], 200);
$memList = api('a', 'GET', "$api/channels/{$chId}/members", [], 200);
$byId = collect($memList['members'])->keyBy('user_id');
check(($byId[$users['a']->id]['is_online'] ?? false) === true, 'owner is online after state()');
check(($byId[$users['d']->id]['is_online'] ?? true) === false, 'member is offline before heartbeat');
check($byId[$users['a']->id]['last_seen_at'] !== null, 'last_seen_at recorded');

// 3. Send message & test reactions toggle + allowlist + outsider block
$send = api('d', 'POST', "$api/channels/{$chId}/messages", [
    'body' => 'Kiểm thử cảm xúc và ghim tin nhắn',
    'client_req_id' => (string) Str::uuid(),
], 201);
$msgId = (int) $send['message']['id'];

api('d', 'POST', "$api/messages/{$msgId}/reactions", ['emoji' => '<script>'], 422);
api('c', 'POST', "$api/messages/{$msgId}/reactions", ['emoji' => '👍'], 403);

$r1 = api('d', 'POST', "$api/messages/{$msgId}/reactions", ['emoji' => '👍'], 200);
check(($r1['reacted'] ?? false) === true, 'member adds thumbs up');
check(($r1['message']['reactions'][0]['count'] ?? 0) === 1 && ($r1['message']['reactions'][0]['reacted_by_me'] ?? false) === true, 'reaction count=1 mine=true');

$r2 = api('a', 'POST', "$api/messages/{$msgId}/reactions", ['emoji' => '👍'], 200);
check(($r2['message']['reactions'][0]['count'] ?? 0) === 2, 'second user increments reaction count=2');

$r3 = api('d', 'POST', "$api/messages/{$msgId}/reactions", ['emoji' => '👍'], 200);
check(($r3['reacted'] ?? true) === false && ($r3['message']['reactions'][0]['count'] ?? 0) === 1, 'toggle removes own reaction');

// 4. Pin / Unpin RBAC (member denied, moderator allowed, owner allowed)
api('d', 'POST', "$api/messages/{$msgId}/pin", [], 403);

$pinMod = api('b', 'POST', "$api/messages/{$msgId}/pin", [], 200);
check(($pinMod['pinned'] ?? false) === true && ($pinMod['message']['pinned'] ?? false) === true, 'moderator can pin message');

$pinsList = api('d', 'GET', "$api/channels/{$chId}/pins", [], 200);
check(count($pinsList['pins']) === 1 && (int) $pinsList['pins'][0]['id'] === $msgId, 'member can list pinned messages');

$sync = api('d', 'GET', "$api/channels/{$chId}/sync?after_id={$msgId}&since=".urlencode(now()->subSeconds(5)->toIso8601String()), [], 200);
check((int) ($sync['channel']['pinned_count'] ?? -1) === 1, 'sync includes pinned_count=1');
check(in_array($users['a']->id, $sync['online_user_ids'] ?? [], true), 'sync includes online_user_ids');

$unpinOwner = api('a', 'POST', "$api/messages/{$msgId}/pin", [], 200);
check(($unpinOwner['pinned'] ?? true) === false, 'owner can unpin message');

// 5. DM allows either participant to pin
$dm = api('a', 'POST', "$api/direct", ['user_id' => $users['d']->id], 200);
$dmId = (int) $dm['channel']['id'];
$dmSend = api('d', 'POST', "$api/channels/{$dmId}/messages", [
    'body' => 'Ghi chú DM cần ghim',
    'client_req_id' => (string) Str::uuid(),
], 201);
$dmMsgId = (int) $dmSend['message']['id'];
$dmPin = api('d', 'POST', "$api/messages/{$dmMsgId}/pin", [], 200);
check(($dmPin['pinned'] ?? false) === true, 'DM participant can pin in DM');

// 6. Query budget check for formatCollection (1 vs 50 messages <= 6 queries)
$chModel = Channel::findOrFail($chId);
$msgSvc = app(MessageService::class);
for ($i = 0; $i < 49; $i++) {
    api('d', 'POST', "$api/channels/{$chId}/messages", [
        'body' => "Tin thứ {$i}",
        'client_req_id' => (string) Str::uuid(),
    ], 201);
}
$rows1 = $chModel->messages()->with(['attachments', 'replyTo'])->limit(1)->get();
$rows50 = $chModel->messages()->with(['attachments', 'replyTo'])->limit(50)->get();
DB::flushQueryLog();
DB::enableQueryLog();
$msgSvc->formatCollection($chModel, $rows1, (int) $users['a']->id);
$q1 = count(DB::getQueryLog());
DB::flushQueryLog();
$msgSvc->formatCollection($chModel, $rows50, (int) $users['a']->id);
$q50 = count(DB::getQueryLog());
check($q1 === $q50 && $q50 <= 6, "formatCollection constant queries: 1={$q1}, 50={$q50} (<=6)");

// 7. SSR workspace renders cleanly with new reactions/pins markup
$pageHtml = html('a', 'GET', "/modules/discuss?channel={$chId}", [], 200);
check(str_contains($pageHtml, 'dsc-toggle-pins') && str_contains($pageHtml, 'data-tab="pins"'), 'SSR renders pins button & tab');

// 8. Retracted message cannot be reacted or pinned
api('a', 'POST', "$api/messages/{$msgId}/retract", ['edit_version' => 1, 'reason' => 'Dọn tin kiểm thử'], 200);
api('d', 'POST', "$api/messages/{$msgId}/reactions", ['emoji' => '❤️'], 409);
api('a', 'POST', "$api/messages/{$msgId}/pin", [], 409);

echo "PASS\n";
