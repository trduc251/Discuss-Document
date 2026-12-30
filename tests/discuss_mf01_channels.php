<?php

// php tests/discuss_mf01_channels.php <ERP root>
require __DIR__.'/discuss_fixture.php';

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

$base = '/modules/discuss/api';

// 1. Create Public channel with initial member list (excludes unauthorized user 'c')
$pubRes = api('a', 'POST', $base.'/channels', [
    'name' => 'Công bố toàn công ty',
    'purpose' => 'Thông báo chung',
    'visibility' => 'public',
    'member_ids' => [$users['b']->id, $users['c']->id],
], 201);
$pubId = (int) $pubRes['channel']['id'];
check($pubRes['channel']['visibility'] === 'public' && $pubRes['channel']['row_version'] === 1, 'public channel created');
check(DB::table('dsc_channel_members')->where('channel_id', $pubId)->where('user_id', $users['c']->id)->count() === 0, 'unauthorized user c not added');
check(DB::table('dsc_channel_members')->where('channel_id', $pubId)->where('user_id', $users['b']->id)->where('status', 'active')->exists(), 'authorized member b added');

// 2. Discover & Join public channel as user 'd'
$disc = api('d', 'GET', $base.'/channels/discover', [], 200);
check(collect($disc['channels'])->contains('id', $pubId), 'd discovers public channel');
api('d', 'POST', $base."/channels/{$pubId}/join", [], 200);
$discAfter = api('d', 'GET', $base.'/channels/discover', [], 200);
check(! collect($discAfter['channels'])->contains('id', $pubId), 'joined public channel leaves discover list');

// 3. Create Private channel; outsider 'd' cannot view, discover, or join
$privRes = api('a', 'POST', $base.'/channels', [
    'name' => 'Phòng họp kín',
    'purpose' => 'Nội bộ lãnh đạo',
    'visibility' => 'private',
], 201);
$privId = (int) $privRes['channel']['id'];
$discPriv = api('d', 'GET', $base.'/channels/discover', [], 200);
check(! collect($discPriv['channels'])->contains('id', $privId), 'private channel hidden from discover');
api('d', 'GET', $base."/channels/{$privId}", [], 404);
api('d', 'POST', $base."/channels/{$privId}/join", [], 403);

// 4. Avatar upload & streaming with ACL check
$tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$avatarFile = UploadedFile::fake()->createWithContent('avatar.png', $tinyPng);
$updRes = api('a', 'POST', $base."/channels/{$privId}", [
    'name' => 'Phòng họp kín v2',
    'purpose' => 'Cập nhật mục đích',
    'row_version' => 1,
], 200, ['avatar' => $avatarFile]);
check($updRes['channel']['has_avatar'] === true && $updRes['channel']['row_version'] === 2, 'channel update + avatar stored and version incremented');
// Outsider cannot read private channel avatar
html('d', 'GET', "/modules/discuss/channels/{$privId}/avatar", [], 404);
// Owner can read avatar
html('a', 'GET', "/modules/discuss/channels/{$privId}/avatar", [], 200);

// 5. Optimistic locking conflict on stale row_version
api('a', 'POST', $base."/channels/{$privId}", [
    'name' => 'Stale',
    'row_version' => 1,
], 409);

// 6. Change visibility requires confirmation & reason + writes audit log
api('a', 'POST', $base."/channels/{$privId}/visibility", [
    'visibility' => 'public',
    'row_version' => 2,
    'confirmed' => 0,
    'reason' => 'Thử nghiệm',
], 422);
api('a', 'POST', $base."/channels/{$privId}/visibility", [
    'visibility' => 'public',
    'row_version' => 2,
    'confirmed' => 1,
    'reason' => '',
], 422);
$visRes = api('a', 'POST', $base."/channels/{$privId}/visibility", [
    'visibility' => 'public',
    'row_version' => 2,
    'confirmed' => 1,
    'reason' => 'Mở rộng cho toàn bộ nhân viên theo quyết định G0',
], 200);
check($visRes['channel']['visibility'] === 'public' && $visRes['channel']['row_version'] === 3, 'visibility changed private -> public');
$visAudit = DB::table('dsc_audit_logs')->where(['entity_id' => $privId, 'action' => 'visibility_change'])->first();
check($visAudit !== null && $visAudit->reason !== '' && str_contains((string) $visAudit->before_state, 'private') && str_contains((string) $visAudit->after_state, 'public'), 'visibility change audit has before/after/reason');

// Non-owner cannot change visibility
api('a', 'POST', $base."/channels/{$privId}/members", ['email' => 'b@example.test'], 200);
api('b', 'POST', $base."/channels/{$privId}/visibility", [
    'visibility' => 'private',
    'row_version' => 4,
    'confirmed' => 1,
    'reason' => 'Không được phép',
], 403);

// 7. Direct Message creation and duplicate prevention (A->B and B->A yield same channel)
api('a', 'POST', $base.'/direct', ['user_id' => $users['a']->id], 422);
api('a', 'POST', $base.'/direct', ['user_id' => $users['c']->id], 422);
$dm1 = api('a', 'POST', $base.'/direct', ['user_id' => $users['b']->id], 200);
$dm2 = api('b', 'POST', $base.'/direct', ['user_id' => $users['a']->id], 200);
$dmId = (int) $dm1['channel']['id'];
check($dmId === (int) $dm2['channel']['id'] && $dm1['channel']['kind'] === 'direct', 'DM prevents duplicate pairs in both directions');
check(DB::table('dsc_direct_pairs')->count() === 1, 'single direct_pairs row exists');
// Outsider cannot see DM
api('d', 'GET', $base."/channels/{$dmId}", [], 404);
// DM forbids admin actions
api('a', 'POST', $base."/channels/{$dmId}", ['name' => 'Hacked', 'row_version' => 1], 403);
api('a', 'POST', $base."/channels/{$dmId}/members", ['email' => 'd@example.test'], 403);
api('a', 'POST', $base."/channels/{$dmId}/archive", ['archived' => 1], 403);
api('a', 'POST', $base."/channels/{$dmId}/leave", [], 403);

// 8. Member roles, leave, owner cannot leave before transfer, transfer ownership
// Promote d in pubId -> invite/remove rules
$pubVer = (int) DB::table('dsc_channels')->where('id', $pubId)->value('row_version');
api('b', 'POST', $base."/channels/{$pubId}/members/role", ['user_id' => $users['d']->id, 'role' => 'moderator', 'row_version' => $pubVer], 403);
api('a', 'POST', $base."/channels/{$pubId}/members/role", ['user_id' => $users['d']->id, 'role' => 'moderator', 'row_version' => $pubVer], 200);
$pubVer++;
// Owner cannot leave while other members exist
api('a', 'POST', $base."/channels/{$pubId}/leave", [], 409);
// Member b can leave
api('b', 'POST', $base."/channels/{$pubId}/leave", [], 200);
check(! DB::table('dsc_channel_members')->where(['channel_id' => $pubId, 'user_id' => $users['b']->id, 'status' => 'active'])->exists(), 'member left channel');
$pubVer++;
// Transfer ownership from a to d
$tx = api('a', 'POST', $base."/channels/{$pubId}/transfer-ownership", [
    'user_id' => $users['d']->id,
    'row_version' => $pubVer,
    'reason' => 'Bàn giao điều hành',
], 200);
check((int) $tx['owner_id'] === (int) $users['d']->id, 'ownership transferred to d');
$oldOwnerRole = DB::table('dsc_channel_members')->where(['channel_id' => $pubId, 'user_id' => $users['a']->id])->value('role');
check($oldOwnerRole === 'moderator', 'previous owner becomes moderator');
check(DB::table('dsc_audit_logs')->where(['entity_id' => $pubId, 'action' => 'transfer_ownership'])->exists(), 'transfer_ownership audit logged');
// Former owner now cannot archive, new owner can archive and restore
$pubVer = (int) $tx['row_version'];
api('a', 'POST', $base."/channels/{$pubId}/archive", ['archived' => 1, 'row_version' => $pubVer], 403);
// Former owner (now moderator) can leave
api('a', 'POST', $base."/channels/{$pubId}/leave", [], 200);
$pubVer++;
// Solo owner 'd' cannot leave either -> must archive
api('d', 'POST', $base."/channels/{$pubId}/leave", [], 409);
api('d', 'POST', $base."/channels/{$pubId}/archive", ['archived' => 1, 'row_version' => $pubVer], 200);
$pubVer++;
api('d', 'POST', $base."/channels/{$pubId}/archive", ['archived' => 0, 'row_version' => $pubVer], 200);

// 9. Directory users endpoint excludes unauthorized 'c' and self 'a'
$dirRes = api('a', 'GET', $base.'/users?q=User', [], 200);
$dirIds = collect($dirRes['users'])->pluck('id')->all();
check(! in_array($users['a']->id, $dirIds, true) && ! in_array($users['c']->id, $dirIds, true) && in_array($users['b']->id, $dirIds, true), 'directory lists only eligible other users');

echo "PASS $n\n";
