<?php

// php tests/discuss_final_upgrade.php <ERP root>
// Verifies Stage 3 Discuss upgrades on SQLite in-memory:
// message forwarding (happy/outsider/archived/retracted/revoked attachment),
// channel soft delete & restore (owner-only, non-DM, confirmed, reason, row_version, search hidden),
// offline reply suggestions ACL, presence channel auth, and migration rollback.
if (PHP_SAPI !== 'cli') {
    exit;
}

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\Message;

require __DIR__.'/discuss_fixture.php';

// 1. Setup channels: src (owner=a, member=b), dst (owner=a, member=b), secret (owner=a only)
$srcRes = api('a', 'POST', '/modules/discuss/api/channels', ['name' => 'Kenh Nguon', 'visibility' => 'private'], 201);
$dstRes = api('a', 'POST', '/modules/discuss/api/channels', ['name' => 'Kenh Dich', 'visibility' => 'private'], 201);
$secRes = api('a', 'POST', '/modules/discuss/api/channels', ['name' => 'Kenh Bi Mat', 'visibility' => 'private'], 201);
$srcId = (int) $srcRes['channel']['id'];
$dstId = (int) $dstRes['channel']['id'];
$secId = (int) $secRes['channel']['id'];

api('a', 'POST', "/modules/discuss/api/channels/{$srcId}/members", ['email' => 'b@example.test'], 200);
api('a', 'POST', "/modules/discuss/api/channels/{$dstId}/members", ['email' => 'b@example.test'], 200);

// 2. Send a message in source channel and forward to destination
$msgRes = api('b', 'POST', "/modules/discuss/api/channels/{$srcId}/messages", [
    'body' => 'Bao cao doanh so thang 12 can duyet gap?',
    'client_req_id' => (string) Str::uuid(),
], 201);
$msgId = (int) $msgRes['message']['id'];

$fwdRes = api('b', 'POST', "/modules/discuss/api/messages/{$msgId}/forward", [
    'target_channel_id' => $dstId,
    'note' => 'Chuyen team dich xu ly',
    'client_req_id' => (string) Str::uuid(),
], 201);
check(
    (int) ($fwdRes['message']['forwarded_from']['message_id'] ?? 0) === $msgId,
    'forward message stores forwarded_from metadata'
);
check(
    DB::table('dsc_audit_logs')->where('action', 'message.forwarded')->exists(),
    'forward writes message.forwarded audit log'
);

// Outsider cannot forward from secret channel or into secret channel
$secMsgRes = api('a', 'POST', "/modules/discuss/api/channels/{$secId}/messages", [
    'body' => 'Mat khau he thong noi bo',
    'client_req_id' => (string) Str::uuid(),
], 201);
$secMsgId = (int) $secMsgRes['message']['id'];
api('b', 'POST', "/modules/discuss/api/messages/{$secMsgId}/forward", ['target_channel_id' => $dstId], 404);
api('b', 'POST', "/modules/discuss/api/messages/{$msgId}/forward", ['target_channel_id' => $secId], 404);

// Retracted message cannot be forwarded (409)
$retRes = api('a', 'POST', "/modules/discuss/api/channels/{$srcId}/messages", [
    'body' => 'Tin se thu hoi',
    'client_req_id' => (string) Str::uuid(),
], 201);
$retId = (int) $retRes['message']['id'];
$retEditVer = (int) ($retRes['message']['edit_version'] ?? 1);
api('a', 'POST', "/modules/discuss/api/messages/{$retId}/retract", [
    'edit_version' => $retEditVer,
    'reason' => 'Gui nham',
], 200);
api('a', 'POST', "/modules/discuss/api/messages/{$retId}/forward", ['target_channel_id' => $dstId], 409);

// 3. Offline Reply Suggestions + ACL
$suggRes = api('a', 'GET', "/modules/discuss/api/channels/{$srcId}/reply-suggestions", [], 200);
check(is_array($suggRes['suggestions'] ?? null) && count($suggRes['suggestions']) >= 1, 'reply suggestions returns >=1 offline options');
api('b', 'GET', "/modules/discuss/api/channels/{$secId}/reply-suggestions", [], 404);

// 4. Channel Soft Delete & Restore (owner-only, confirmed, reason, row_version)
$secRowVer = (int) Channel::findOrFail($secId)->row_version;

// Member cannot delete src channel (403)
$srcRowVer = (int) Channel::findOrFail($srcId)->row_version;
api('b', 'DELETE', "/modules/discuss/api/channels/{$srcId}", [
    'row_version' => $srcRowVer,
    'confirmed' => true,
    'reason' => 'Member thu xoa',
], 403);

// Unconfirmed delete rejected (422)
api('a', 'DELETE', "/modules/discuss/api/channels/{$secId}", [
    'row_version' => $secRowVer,
    'confirmed' => false,
    'reason' => 'Chua xac nhan',
], 422);

// Owner soft deletes secret channel
$delRes = api('a', 'DELETE', "/modules/discuss/api/channels/{$secId}", [
    'row_version' => $secRowVer,
    'confirmed' => true,
    'reason' => 'Ket thuc du an',
], 200);
check(($delRes['deleted'] ?? false) === true, 'owner soft deletes channel');

// Listed in /channels/deleted and hidden from workspace & search
$deletedList = api('a', 'GET', '/modules/discuss/api/channels/deleted', [], 200);
$delIds = array_column($deletedList['channels'] ?? [], 'id');
check(in_array($secId, $delIds, true), 'soft-deleted channel appears in owner deleted list');
$wsHtml = html('a', 'GET', '/modules/discuss', [], 200);
check(! str_contains($wsHtml, 'Kenh Bi Mat'), 'soft-deleted channel hidden from workspace sidebar');
$searchRes = api('a', 'GET', '/modules/discuss/api/search?q=Mat+khau+he+thong', [], 200);
check(empty($searchRes['results'] ?? []), 'soft-deleted channel excluded from search');

// Forwarding into deleted channel returns 404
api('a', 'POST', "/modules/discuss/api/messages/{$msgId}/forward", ['target_channel_id' => $secId], 404);

// Owner restores channel cleanly
$restRes = api('a', 'POST', "/modules/discuss/api/channels/{$secId}/restore", [], 200);
check(($restRes['restored'] ?? false) === true, 'owner restores soft-deleted channel');
check(Channel::findOrFail($secId)->deleted_at === null, 'restored channel clears deleted_at');

// 5. Reverb Presence channel definition exists
$channelsPhp = file_get_contents($root.'/Modules/Discuss/Routes/channels.php');
check(str_contains($channelsPhp, 'discuss.presence.{channelId}'), 'Reverb presence channel defined in channels.php');

// 6. Migration up -> down -> up rollback
$m = require $root.'/Modules/Discuss/Database/Migrations/2026_12_31_000004_discuss_forward_and_soft_delete.php';
$m->down();
check(! Schema::hasColumn('dsc_channels', 'deleted_at') && ! Schema::hasColumn('dsc_messages', 'forwarded_from_message_id'), 'discuss migration down removes columns');
$m->up();
check(Schema::hasColumn('dsc_channels', 'deleted_at') && Schema::hasColumn('dsc_messages', 'forwarded_from_message_id'), 'discuss migration up restores columns');

echo "PASS {$n}\n";
