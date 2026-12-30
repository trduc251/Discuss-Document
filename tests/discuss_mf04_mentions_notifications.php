<?php

// php tests/discuss_mf04_mentions_notifications.php <ERP root>
require __DIR__.'/discuss_fixture.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Discuss\Contracts\DiscussNotificationGateway;

$base = '/modules/discuss/api';

$chRes = api('a', 'POST', $base.'/channels', [
    'name' => 'Kênh Mention',
    'visibility' => 'private',
    'member_ids' => [$users['b']->id, $users['d']->id, $users['e']->id],
], 201);
$chId = (int) $chRes['channel']['id'];

// 1. Tagging an outsider (not in channel) -> 422
api('a', 'POST', $base."/channels/{$chId}/messages", [
    'body' => "Xin chào <@{$users['c']->id}>",
    'client_req_id' => (string) Str::uuid(),
], 422);

// 2. Multi-mention in one message -> saves dsc_message_mentions + sends deduplicated notifications
$body = "Nhờ <@{$users['b']->id}>, <@{$users['d']->id}> và nhắc lại <@{$users['b']->id}> xem nhé";
$m1 = api('a', 'POST', $base."/channels/{$chId}/messages", [
    'body' => $body,
    'client_req_id' => (string) Str::uuid(),
], 201);
$m1Id = (int) $m1['message']['id'];

check(DB::table('dsc_message_mentions')->where('message_id', $m1Id)->count() === 2, 'multi-mention deduplicates user IDs in dsc_message_mentions');
check(DB::table('dsc_notifications')->where(['message_id' => $m1Id, 'kind' => 'mention'])->count() === 2, 'exact 2 mention notifications sent (no duplicates)');

// 3. Edit message adds new mention 'e' -> only 'e' gets notified, b/d do NOT get duplicate
api('a', 'PATCH', $base."/messages/{$m1Id}", [
    'body' => "Cập nhật: <@{$users['b']->id}>, <@{$users['d']->id}> và thêm <@{$users['e']->id}>",
    'edit_version' => 1,
], 200);
check(DB::table('dsc_message_mentions')->where('message_id', $m1Id)->count() === 3, 'edit syncs mentions table');
check(DB::table('dsc_notifications')->where(['message_id' => $m1Id, 'kind' => 'mention'])->count() === 3, 'edit notifies only newly mentioned user e');

// 4. Thread reply: d replies to a's message mentioning b -> b gets mention (NOT reply duplicate), a gets reply
$r1 = api('d', 'POST', $base."/channels/{$chId}/messages", [
    'body' => "Gửi <@{$users['b']->id}> kiểm tra",
    'client_req_id' => (string) Str::uuid(),
    'reply_to_id' => $m1Id,
], 201);
$r1Id = (int) $r1['message']['id'];
check(DB::table('dsc_notifications')->where(['message_id' => $r1Id, 'user_id' => $users['a']->id, 'kind' => 'reply'])->count() === 1, 'parent author receives reply notification');
check(DB::table('dsc_notifications')->where(['message_id' => $r1Id, 'user_id' => $users['b']->id, 'kind' => 'mention'])->count() === 1, 'mentioned user b receives mention notification');

// e replies to same thread -> d (previous thread participant) receives thread_reply
$r2 = api('e', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Tôi đã xác nhận nhé',
    'client_req_id' => (string) Str::uuid(),
    'reply_to_id' => $m1Id,
], 201);
$r2Id = (int) $r2['message']['id'];
check(DB::table('dsc_notifications')->where(['message_id' => $r2Id, 'user_id' => $users['d']->id, 'kind' => 'thread_reply'])->count() === 1, 'thread participant d receives thread_reply notification');

// 5. Temporary mute (1h) & unmute
$muteRes = api('b', 'POST', $base."/channels/{$chId}/mute", ['mode' => '1h'], 200);
check($muteRes['muted'] === true && $muteRes['muted_until'] !== null, 'channel temporarily muted for 1h');

$mutedMsg = api('a', 'POST', $base."/channels/{$chId}/messages", [
    'body' => "Ping khi mute <@{$users['b']->id}>",
    'client_req_id' => (string) Str::uuid(),
], 201);
$mutedRow = DB::table('dsc_notifications')->where(['message_id' => $mutedMsg['message']['id'], 'user_id' => $users['b']->id])->first();
check($mutedRow !== null && (bool) $mutedRow->muted === true, 'notification during temp mute is stored with muted=true');

$unmuteRes = api('b', 'POST', $base."/channels/{$chId}/mute", ['mode' => 'off'], 200);
check($unmuteRes['muted'] === false && $unmuteRes['muted_until'] === null, 'channel unmuted');

// 6. Retract message clears dsc_message_mentions and masks snippet in notifications
api('a', 'POST', $base."/messages/{$m1Id}/retract", ['edit_version' => 2, 'reason' => 'Thu hồi kiểm thử'], 200);
check(DB::table('dsc_message_mentions')->where('message_id', $m1Id)->count() === 0, 'retract clears dsc_message_mentions');
$ntfB = api('b', 'GET', $base.'/notifications', [], 200);
$m1Ntf = collect($ntfB['items'])->firstWhere('kind', 'mention');
check(! str_contains(json_encode($ntfB), 'Cập nhật:'), 'retracted message body not leaked in notification preview');

// 7. Cross-module DiscussNotificationGateway idempotency
$gateway = app(DiscussNotificationGateway::class);
$c1 = $gateway->publish('project', 'task-assigned-99', [$users['b']->id, $users['c']->id], $chId, 'Bạn được giao công việc #99', '/modules/project/tasks/99', $users['a']->id);
$c2 = $gateway->publish('project', 'task-assigned-99', [$users['b']->id], $chId, 'Bạn được giao công việc #99', '/modules/project/tasks/99', $users['a']->id);
check($c1 === 1 && $c2 === 0, 'external gateway notifies active member once and skips duplicate + non-member');

// 8. Left channel notification is masked
api('a', 'DELETE', $base."/channels/{$chId}/members/{$users['d']->id}", [], 200);
$ntfD = api('d', 'GET', $base.'/notifications', [], 200);
$masked = collect($ntfD['items'])->first();
check($masked['has_access'] === false && $masked['channel_label'] === 'Kênh không còn quyền truy cập' && $masked['link'] === null, 'left channel notification masked via API');

// 9. Mark single & mark all read
$bNotifId = (int) $ntfB['items'][0]['id'];
api('d', 'POST', $base."/notifications/{$bNotifId}/read", [], 404);
api('b', 'POST', $base."/notifications/{$bNotifId}/read", [], 200);
api('b', 'POST', $base.'/notifications/read-all', [], 200);
$ntfBAfter = api('b', 'GET', $base.'/notifications', [], 200);
check($ntfBAfter['unread_total'] === 0, 'read-all clears unread notifications for b');

echo "PASS $n\n";
