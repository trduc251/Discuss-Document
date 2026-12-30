<?php

// php tests/discuss_mf02_revisions.php <ERP root>
require __DIR__.'/discuss_fixture.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$base = '/modules/discuss/api';

$chRes = api('a', 'POST', $base.'/channels', [
    'name' => 'Kênh Lịch Sử',
    'visibility' => 'private',
    'member_ids' => [$users['b']->id, $users['d']->id],
], 201);
$chId = (int) $chRes['channel']['id'];
// Promote 'b' to moderator
api('a', 'POST', $base."/channels/{$chId}/members/role", ['user_id' => $users['b']->id, 'role' => 'moderator', 'row_version' => 1], 200);

// Create a message by regular member 'd'
$msgRes = api('d', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Bản gốc ban đầu',
    'client_req_id' => (string) Str::uuid(),
], 201);
$msgId = (int) $msgRes['message']['id'];

// Edit message with reason
$ed1 = api('d', 'PATCH', $base."/messages/{$msgId}", [
    'body' => 'Bản đã chỉnh sửa v2',
    'edit_version' => 1,
    'reason' => 'Sửa chính tả',
], 200);
check($ed1['message']['edit_version'] === 2 && $ed1['message']['edited'] === true && $ed1['message']['edited_at'] !== null, 'message edited with version bump and edited_at');

// Concurrent edit with stale edit_version -> 409
api('d', 'PATCH', $base."/messages/{$msgId}", [
    'body' => 'Ghi đè cũ',
    'edit_version' => 1,
], 409);

// Non-author cannot edit
api('a', 'PATCH', $base."/messages/{$msgId}", [
    'body' => 'Sửa hộ',
    'edit_version' => 2,
], 403);

// Author edits again
api('d', 'PATCH', $base."/messages/{$msgId}", [
    'body' => 'Bản chỉnh sửa v3',
    'edit_version' => 2,
    'reason' => 'Bổ sung ý',
], 200);

// Owner/author/moderator can view before/after content of edited message
$histOwner = api('a', 'GET', $base."/messages/{$msgId}/history", [], 200);
check($histOwner['can_view_content'] === true && count($histOwner['revisions']) === 2, 'owner sees full edit history');
check($histOwner['revisions'][0]['before_body'] === 'Bản gốc ban đầu' && $histOwner['revisions'][0]['after_body'] === 'Bản đã chỉnh sửa v2', 'revision 1 shows accurate before and after');
check($histOwner['revisions'][1]['before_body'] === 'Bản đã chỉnh sửa v2' && $histOwner['revisions'][1]['after_body'] === 'Bản chỉnh sửa v3', 'revision 2 shows accurate before and after');
check($histOwner['revisions'][0]['reason'] === 'Sửa chính tả', 'revision preserves edit reason');

// Another regular member 'e' invited to channel cannot see before/after diff
api('a', 'POST', $base."/channels/{$chId}/members", ['email' => 'e@example.test'], 200);
$histMember = api('e', 'GET', $base."/messages/{$msgId}/history", [], 200);
check($histMember['can_view_content'] === false && $histMember['revisions'][0]['before_body'] === null && $histMember['revisions'][0]['after_body'] === null, 'regular member cannot see before/after diff of another member');
check($histMember['revisions'][0]['reason'] === 'Sửa chính tả', 'regular member still sees timeline metadata');

// Moderator tries to retract without reason -> 422
api('b', 'POST', $base."/messages/{$msgId}/retract", ['edit_version' => 3, 'reason' => ''], 422);

// Moderator retracts d's message with reason
$ret = api('b', 'POST', $base."/messages/{$msgId}/retract", [
    'edit_version' => 3,
    'reason' => 'Nội dung không phù hợp',
], 200);
check($ret['message']['retracted'] === true && $ret['message']['body'] === '', 'moderator retracted message and cleared visible body');
check(DB::table('dsc_message_revisions')->where(['message_id' => $msgId, 'action' => 'moderator_retract'])->exists(), 'moderator_retract recorded in revisions');

// After retraction: regular member (even author 'e') CANNOT see retracted body in history; owner/mod CAN
$histAfterE = api('e', 'GET', $base."/messages/{$msgId}/history", [], 200);
check($histAfterE['can_view_content'] === false && $histAfterE['revisions'][2]['before_body'] === null, 'retracted content hidden from regular member e');
$histAfterD = api('d', 'GET', $base."/messages/{$msgId}/history", [], 200);
check($histAfterD['can_view_content'] === false && $histAfterD['revisions'][2]['before_body'] === null, 'retracted content hidden from non-moderator author d');
$histAfterOwner = api('a', 'GET', $base."/messages/{$msgId}/history", [], 200);
check($histAfterOwner['can_view_content'] === true && $histAfterOwner['revisions'][2]['before_body'] === 'Bản chỉnh sửa v3', 'owner retains retracted snapshot for compliance');

// Moderator CANNOT retract owner's message
$ownerMsg = api('a', 'POST', $base."/channels/{$chId}/messages", [
    'body' => 'Thông báo của chủ kênh',
    'client_req_id' => (string) Str::uuid(),
], 201);
api('b', 'POST', $base.'/messages/'.$ownerMsg['message']['id'].'/retract', [
    'edit_version' => 1,
    'reason' => 'Thử thu hồi của owner',
], 403);

// Sync with updated_messages reports edited/retracted message
$sync = api('e', 'GET', $base."/channels/{$chId}/sync?after_id={$msgId}&since=".urlencode(now()->subMinute()->toIso8601String()), [], 200);
check(in_array($msgId, $sync['retracted_ids'], true), 'sync lists retracted message ID');

echo "PASS $n\n";
