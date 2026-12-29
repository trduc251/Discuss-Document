<?php

// php tests/discuss_extended.php <ERP root>. Runs on SQLite in-memory only.
if (PHP_SAPI !== 'cli') {
    exit;
}

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Discuss\Services\ChannelAccessService;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\StreamedResponse;

$root = realpath($argv[1] ?? __DIR__.'/../../PrivateCore/Runtime');
if (! $root || ! is_file($root.'/vendor/autoload.php')) {
    throw new LogicException('Thiếu ERP.Core');
}
chdir($root);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
if ($app->configurationIsCached()) {
    throw new LogicException('Không dùng cache cấu hình khi test.');
}
$_ENV['CACHE_STORE'] = $_SERVER['CACHE_STORE'] = 'array';
$_ENV['CACHE_PREFIX'] = $_SERVER['CACHE_PREFIX'] = 'dd_dsc_ext_';
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://127.0.0.1:8080/'));
$kernel->bootstrap();
config([
    'database.default' => 'dd_dsc_ext',
    'database.connections.dd_dsc_ext' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'foreign_key_constraints' => true,
    ],
    'queue.default' => 'sync',
    'cache.default' => 'array',
    'session.driver' => 'array',
    'app.debug' => false,
    'hashing.bcrypt.rounds' => 4,
]);
if (DB::connection()->getDatabaseName() !== ':memory:' || ! $app->environment('testing')) {
    throw new LogicException('Unsafe test DB');
}
$dir = storage_path('framework/testing/dd-dsc-ext-'.Str::random(10));
config(['filesystems.disks.local.root' => $dir]);
Storage::forgetDisk('local');
register_shutdown_function(function () use ($dir) {
    if (is_dir($dir)) {
        (new Filesystem)->deleteDirectory($dir);
    }
});
if (Artisan::call('migrate', ['--seed' => true, '--force' => true]) !== 0) {
    throw new Exception(Artisan::output());
}

$users = [];
foreach (['a', 'b', 'c', 'd', 'e'] as $id) {
    $u = User::create(['email' => "$id@example.test", 'name' => "User $id", 'password' => Str::random(32)]);
    if ($id === 'a') {
        $u->givePermissionTo(['access Discuss', 'access Documents']);
    }
    if ($id === 'b') {
        $role = Role::create(['name' => 'demo.dsc.ext', 'guard_name' => 'web']);
        $role->syncPermissions(['access Discuss', 'access Documents']);
        $u->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
    if (in_array($id, ['d', 'e'], true)) {
        $u->givePermissionTo(['access Discuss']);
    }
    $users[$id] = $u;
}

$n = 0;
function check(bool $ok, string $label): void
{
    global $n;
    if (! $ok) {
        throw new Exception("FAIL $label");
    }
    echo ++$n." OK $label\n";
}

$lastResponse = null;
function hit(?string $who, string $url, ?array $post = null, int|string $code = 200, array $files = [], string $accept = 'text/html'): ?string
{
    global $kernel, $users, $lastResponse;
    Auth::forgetGuards();
    if ($who) {
        Auth::setUser($users[$who]);
    }
    $r = Request::create('http://127.0.0.1:8080'.$url, $post === null ? 'GET' : 'POST', $post ?? [], [], $files, ['HTTP_ACCEPT' => $accept]);
    $res = $kernel->handle($r);
    $kernel->terminate($r, $res);
    $lastResponse = $res;
    $exception = $res->exception ?? null;
    if ($code === 'invalid' && $res->getStatusCode() === 302 && $exception instanceof ValidationException) {
        check(true, "rejected invalid input: $url");

        return null;
    }
    if ($res->getStatusCode() !== $code || ($code === 302 && $who && $exception)) {
        if ($exception instanceof ValidationException) {
            echo json_encode($exception->errors(), JSON_UNESCAPED_UNICODE)."\n";
        }
        if ($exception) {
            throw $exception;
        }
        throw new Exception('Unexpected '.$res->getStatusCode()." for $url (expected $code)");
    }
    check(true, "$who $url $code");

    if ($res instanceof StreamedResponse) {
        ob_start();
        $res->sendContent();

        return (string) ob_get_clean();
    }

    return $res->getContent();
}

function fileData(string $name, string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

$d = '/modules/discuss';
$f = '/modules/documents';

// =========================================================================
// C1: ChannelAccessService singleton, channel update, moderator role
// =========================================================================
$cas1 = app(ChannelAccessService::class);
$cas2 = app(ChannelAccessService::class);
check($cas1 === $cas2, 'ChannelAccessService registered as singleton');

hit('a', $d.'/channels', ['name' => 'Kênh Gốc', 'purpose' => 'Mục đích ban đầu'], 302);
$ch1 = (int) DB::table('dsc_channels')->value('id');
$rv = (int) DB::table('dsc_channels')->where('id', $ch1)->value('row_version');

// Invite b, d, e
hit('a', $d.'/members', ['channel' => $ch1, 'email' => 'b@example.test', 'row_version' => $rv], 302);
$rv++;
hit('a', $d.'/members', ['channel' => $ch1, 'email' => 'd@example.test', 'row_version' => $rv], 302);
$rv++;
hit('a', $d.'/members', ['channel' => $ch1, 'email' => 'e@example.test', 'row_version' => $rv], 302);
$rv++;

// Channel update: non-owner 403, stale version 409, owner succeeds with before/after audit
hit('b', $d.'/channels/update', ['channel' => $ch1, 'name' => 'B cố sửa', 'purpose' => 'X', 'row_version' => $rv], 403);
hit('a', $d.'/channels/update', ['channel' => $ch1, 'name' => 'Lệch phiên bản', 'purpose' => 'X', 'row_version' => $rv - 1], 409);
hit('a', $d.'/channels/update', ['channel' => $ch1, 'name' => 'Kênh Đã Cập Nhật', 'purpose' => 'Mục đích mới', 'row_version' => $rv], 302);
$chAfter = DB::table('dsc_channels')->where('id', $ch1)->first();
check($chAfter->name === 'Kênh Đã Cập Nhật' && $chAfter->purpose === 'Mục đích mới' && (int) $chAfter->row_version === $rv + 1, 'channel update persists name/purpose and bumps row_version');
$rv = (int) $chAfter->row_version;

$updateAudit = DB::table('dsc_audit_logs')->where(['entity_type' => 'channel', 'entity_id' => $ch1, 'action' => 'update_channel'])->latest('id')->first();
$before = $updateAudit ? json_decode($updateAudit->before_state, true) : [];
$after = $updateAudit ? json_decode($updateAudit->after_state, true) : [];
check(($before['name'] ?? null) === 'Kênh Gốc' && ($after['name'] ?? null) === 'Kênh Đã Cập Nhật', 'update_channel audit records before_state and after_state');

// Role update: outsider 404, non-owner 403, stale 409, owner self 403, promote b & e to moderator
hit('c', $d.'/members/role', ['channel' => $ch1, 'user' => $users['b']->id, 'role' => 'moderator', 'row_version' => $rv], 403);
hit('b', $d.'/members/role', ['channel' => $ch1, 'user' => $users['d']->id, 'role' => 'moderator', 'row_version' => $rv], 403);
hit('a', $d.'/members/role', ['channel' => $ch1, 'user' => $users['b']->id, 'role' => 'moderator', 'row_version' => $rv - 1], 409);
hit('a', $d.'/members/role', ['channel' => $ch1, 'user' => $users['a']->id, 'role' => 'moderator', 'row_version' => $rv], 403);
hit('a', $d.'/members/role', ['channel' => $ch1, 'user' => $users['b']->id, 'role' => 'moderator', 'row_version' => $rv], 302);
$rv++;
hit('a', $d.'/members/role', ['channel' => $ch1, 'user' => $users['e']->id, 'role' => 'moderator', 'row_version' => $rv], 302);
$rv++;
check(DB::table('dsc_channel_members')->where(['channel_id' => $ch1, 'user_id' => $users['b']->id])->value('role') === 'moderator', 'b promoted to moderator');
$roleAudit = DB::table('dsc_audit_logs')->where(['entity_type' => 'channel', 'entity_id' => $ch1, 'action' => 'member_role'])->orderBy('id')->first();
$rb = $roleAudit ? json_decode($roleAudit->before_state, true) : [];
$ra = $roleAudit ? json_decode($roleAudit->after_state, true) : [];
check(($rb['role'] ?? null) === 'member' && ($ra['role'] ?? null) === 'moderator', 'member_role audit records before/after');

// Moderator permissions: blocked from owner, other moderator, archive, updateChannel, member_role
hit('b', $d.'/members', ['channel' => $ch1, 'remove' => $users['a']->id, 'row_version' => $rv], 403);
hit('b', $d.'/members', ['channel' => $ch1, 'remove' => $users['e']->id, 'row_version' => $rv], 403);
hit('b', $d.'/archive', ['channel' => $ch1, 'archived' => 1, 'row_version' => $rv], 403);
hit('b', $d.'/channels/update', ['channel' => $ch1, 'name' => 'Hack', 'row_version' => $rv], 403);
hit('b', $d.'/members/role', ['channel' => $ch1, 'user' => $users['d']->id, 'role' => 'moderator', 'row_version' => $rv], 403);

// Moderator can remove regular member d and re-invite d
hit('b', $d.'/members', ['channel' => $ch1, 'remove' => $users['d']->id, 'row_version' => $rv], 302);
$rv++;
check(DB::table('dsc_channel_members')->where(['channel_id' => $ch1, 'user_id' => $users['d']->id])->value('status') === 'removed', 'moderator removes regular member');
hit('b', $d.'/members', ['channel' => $ch1, 'email' => 'd@example.test', 'row_version' => $rv], 302);
$rv++;
check(DB::table('dsc_channel_members')->where(['channel_id' => $ch1, 'user_id' => $users['d']->id])->value('status') === 'active', 'moderator re-invites regular member');

// Regular member d cannot invite or remove
hit('d', $d.'/members', ['channel' => $ch1, 'remove' => $users['b']->id, 'row_version' => $rv], 403);
hit('d', $d.'/members', ['channel' => $ch1, 'email' => 'e@example.test', 'row_version' => $rv], 403);

// Owner uploads local file; moderator b revokes & reinstates for d; member d cannot revoke
hit('a', $d.'/messages', [
    'channel' => $ch1,
    'request_id' => (string) Str::uuid(),
    'body' => 'Tệp để moderator quản lý',
], 302, ['attachment' => fileData('mod-managed.txt', 'MOD-FILE-OK')]);
$localAttId = (int) DB::table('dsc_message_attachments')->where('original_name', 'mod-managed.txt')->value('id');
hit('d', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $localAttId, 'user' => $users['e']->id], 403);
hit('b', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $localAttId, 'user' => $users['d']->id, 'reason' => 'Mod thu hồi'], 302);
hit('d', $d."/attachments/{$localAttId}", null, 404);
hit('b', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $localAttId, 'user' => $users['d']->id, 'reinstate' => 1], 302);
check(hit('d', $d."/attachments/{$localAttId}") === 'MOD-FILE-OK', 'moderator reinstated attachment for d');

// Archived channel blocks all writes with 409 (while unauthorized still gets 403 first)
hit('a', $d.'/archive', ['channel' => $ch1, 'archived' => 1, 'row_version' => $rv], 302);
$rv++;
hit('b', $d.'/channels/update', ['channel' => $ch1, 'name' => 'No', 'row_version' => $rv], 403);
hit('a', $d.'/channels/update', ['channel' => $ch1, 'name' => 'No', 'row_version' => $rv], 409);
hit('a', $d.'/members/role', ['channel' => $ch1, 'user' => $users['d']->id, 'role' => 'moderator', 'row_version' => $rv], 409);
hit('a', $d.'/members', ['channel' => $ch1, 'remove' => $users['d']->id, 'row_version' => $rv], 409);
hit('a', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $localAttId, 'user' => $users['d']->id], 409);
hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'Blocked'], 409);
hit('a', $d.'/archive', ['channel' => $ch1, 'archived' => 0, 'row_version' => $rv], 302);
$rv++;

// =========================================================================
// C2: Notifications center, left-channel masking, mark single/all read
// =========================================================================
hit('a', $d.'/channels', ['name' => 'Kênh Mật Sau Khi Rời'], 302);
$chSecret = (int) DB::table('dsc_channels')->where('name', 'Kênh Mật Sau Khi Rời')->value('id');
hit('a', $d.'/members', ['channel' => $chSecret, 'email' => 'd@example.test'], 302);
hit('a', $d.'/messages', [
    'channel' => $chSecret,
    'request_id' => (string) Str::uuid(),
    'body' => 'BÍ-MẬT-CHỈ-TRONG-KÊNH-NÀY',
    'mention' => $users['d']->id,
], 302);

// Clear previous notifications for d in ch1? Keep track via explicit mute test:
hit('a', $d.'/messages', [
    'channel' => $ch1,
    'request_id' => (string) Str::uuid(),
    'body' => 'Ping d trong ch1',
    'mention' => $users['d']->id,
], 302);
$dCh1NtfId = (int) DB::table('dsc_notifications')->where(['channel_id' => $ch1, 'user_id' => $users['d']->id, 'kind' => 'mention'])->latest('id')->value('id');

// Add muted channel chMuted for d
hit('a', $d.'/channels', ['name' => 'Kênh Tắt Nhắc'], 302);
$chMuted = (int) DB::table('dsc_channels')->where('name', 'Kênh Tắt Nhắc')->value('id');
hit('a', $d.'/members', ['channel' => $chMuted, 'email' => 'd@example.test'], 302);
hit('d', $d.'/mute', ['channel' => $chMuted, 'muted' => 1], 302);
hit('a', $d.'/messages', [
    'channel' => $chMuted,
    'request_id' => (string) Str::uuid(),
    'body' => 'Tin bị tắt nhắc',
    'mention' => $users['d']->id,
], 302);

// Remove d from chSecret and force an unread notification row to verify masking even if unread
hit('a', $d.'/members', ['channel' => $chSecret, 'remove' => $users['d']->id], 302);
$secretNtfId = (int) DB::table('dsc_notifications')->where(['channel_id' => $chSecret, 'user_id' => $users['d']->id, 'kind' => 'mention'])->value('id');
DB::table('dsc_notifications')->where('id', $secretNtfId)->update(['read_at' => null]);

$ntfHtml = hit('d', $d.'?scope=notifications');
check(str_contains($ntfHtml, 'Kênh không còn quyền truy cập'), 'notifications center masks left channel label');
check(! str_contains($ntfHtml, 'Kênh Mật Sau Khi Rời') && ! str_contains($ntfHtml, 'BÍ-MẬT-CHỈ-TRONG-KÊNH-NÀY') && ! str_contains($ntfHtml, "?channel={$chSecret}"), 'notifications center hides left channel name, body, and link');
check(str_contains($ntfHtml, 'Ping d trong ch1') && str_contains($ntfHtml, 'Tắt nhắc'), 'notifications center shows active mention and muted status');
check(str_contains($ntfHtml, 'Thông báo') && str_contains($ntfHtml, 'href="?scope=notifications"'), 'sidebar links to notifications center');

// Unread total excludes muted AND left channel!
$expectedUnreadD = (int) DB::table('dsc_notifications')
    ->where('user_id', $users['d']->id)
    ->whereIn('channel_id', [$ch1, $chMuted])
    ->whereNull('read_at')
    ->where('muted', false)
    ->count();
check(str_contains($ntfHtml, "{$expectedUnreadD} chưa đọc"), "unread total ({$expectedUnreadD}) excludes muted and left channels");

// Cannot mark someone else's notification read -> 404
hit('b', $d.'/notifications/read', ['notification' => $dCh1NtfId], 404);
// Mark single read
hit('d', $d.'/notifications/read', ['notification' => $dCh1NtfId], 302);
check(DB::table('dsc_notifications')->where('id', $dCh1NtfId)->value('read_at') !== null, 'single notification marked read');
// Mark all read for d does not touch b's notifications
$bUnreadBefore = (int) DB::table('dsc_notifications')->where('user_id', $users['b']->id)->whereNull('read_at')->count();
hit('d', $d.'/notifications/read', ['all' => 1], 302);
check((int) DB::table('dsc_notifications')->where('user_id', $users['d']->id)->whereNull('read_at')->count() === 0, 'all notifications marked read for d');
check((int) DB::table('dsc_notifications')->where('user_id', $users['b']->id)->whereNull('read_at')->count() === $bUnreadBefore, 'mark all read does not affect other users');

// Limit 50 notifications in center
for ($i = 1; $i <= 55; $i++) {
    DB::table('dsc_notifications')->insert([
        'event_key' => "bulk-cap-{$i}",
        'user_id' => $users['d']->id,
        'channel_id' => $ch1,
        'kind' => 'channel_invite',
        'muted' => false,
        'created_at' => now(),
    ]);
}
$cappedHtml = hit('d', $d.'?scope=notifications');
check(substr_count($cappedHtml, 'class="msg"') === 50, 'notifications center caps list at 50 latest rows');

// =========================================================================
// C3: Safe JSON poll endpoint & DOM-safe opt-in refresh UI
// =========================================================================
// Create restricted Documents ref in ch1 (owned by a, not shared with d)
hit('a', $f.'/folders', ['name' => 'Kho Polling'], 302);
$folderId = (int) DB::table('doc_folders')->value('id');
hit('a', $f.'/upload', [
    'title' => 'Tài Liệu Mật Poll',
    'folder' => $folderId,
    'request_id' => (string) Str::uuid(),
], 302, ['file' => fileData('secret-poll.txt', 'POLL-SECRET')]);
$docRow = DB::table('doc_documents')->first();
$docId = (int) $docRow->id;
$docCode = (string) $docRow->code;

hit('a', $d.'/messages', [
    'channel' => $ch1,
    'request_id' => (string) Str::uuid(),
    'body' => 'Tin có doc hạn chế',
    'document_code' => $docCode,
], 302);
$docMsgId = (int) DB::table('dsc_messages')->where('body', 'Tin có doc hạn chế')->value('id');

hit('a', $d.'/messages', [
    'channel' => $ch1,
    'request_id' => (string) Str::uuid(),
    'body' => 'TIN-SẼ-THUHỒI-POLL',
], 302);
$retPollId = (int) DB::table('dsc_messages')->where('body', 'TIN-SẼ-THUHỒI-POLL')->value('id');
hit('a', $d.'/revise', ['channel' => $ch1, 'message' => $retPollId, 'revision' => 1, 'retract' => 1], 302);

// Revoke local attachment for d again to test revoked flag in poll JSON
hit('a', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $localAttId, 'user' => $users['d']->id, 'reason' => 'Test poll'], 302);

// Auth & ACL checks on poll
hit(null, $d."/poll?channel={$ch1}", null, 401, [], 'application/json');
hit('c', $d."/poll?channel={$ch1}", null, 403, [], 'application/json');
hit('d', $d."/poll?channel={$chSecret}", null, 404, [], 'application/json');

$pollRaw = hit('d', $d."/poll?channel={$ch1}&after_id=0&since_version=0", null, 200, [], 'application/json');
$cacheCtl = (string) $lastResponse->headers->get('Cache-Control');
check(str_contains($cacheCtl, 'no-store') && str_contains($cacheCtl, 'private'), 'poll response sets Cache-Control private, no-store');
$pollData = json_decode($pollRaw, true);
check($pollData['channel']['id'] === $ch1 && $pollData['channel']['name'] === 'Kênh Đã Cập Nhật' && $pollData['channel_changed'] === true, 'poll returns channel metadata and channel_changed');

$byId = collect($pollData['messages'])->keyBy('id');
check($byId->has($retPollId) && $byId[$retPollId]['retracted'] === true && $byId[$retPollId]['body'] === '' && $byId[$retPollId]['attachments'] === [], 'poll masks retracted message body and attachments');
check(in_array($retPollId, $pollData['retracted_ids'], true), 'poll includes retracted message ID in retracted_ids');

$docAttPoll = $byId[$docMsgId]['attachments'][0] ?? [];
check(($docAttPoll['allowed'] ?? null) === false && ($docAttPoll['label'] ?? null) === 'Tài liệu bị giới hạn' && ! str_contains($pollRaw, 'Tài Liệu Mật Poll') && ! str_contains($pollRaw, 'secret-poll.txt'), 'poll masks restricted documents_ref metadata');

// Sharing the document with b (who has access Documents) reveals its metadata in b's poll JSON, while d stays restricted
hit('a', $f.'/access', ['document' => $docId, 'email' => 'b@example.test'], 302);
$sharedPoll = json_decode(hit('b', $d."/poll?channel={$ch1}&after_id=0", null, 200, [], 'application/json'), true);
$sharedDocAtt = collect($sharedPoll['messages'])->keyBy('id')[$docMsgId]['attachments'][0] ?? [];
check(($sharedDocAtt['allowed'] ?? null) === true && ($sharedDocAtt['can_download'] ?? null) === true && str_contains((string) ($sharedDocAtt['label'] ?? ''), 'Tài Liệu Mật Poll'), 'poll reveals shared documents_ref metadata for authorized member');

$localAttPoll = collect($pollData['messages'])->flatMap(fn ($m) => $m['attachments'])->firstWhere('id', $localAttId);
check(($localAttPoll['revoked'] ?? null) === true && ($localAttPoll['allowed'] ?? null) === false, 'poll marks revoked local_upload');

// Incremental after_id returns only newer messages
$newBody = 'Tin mới sau after_id';
hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => $newBody], 302);
$incData = json_decode(hit('d', $d."/poll?channel={$ch1}&after_id={$retPollId}&since_version={$pollData['channel']['row_version']}", null, 200, [], 'application/json'), true);
check(count($incData['messages']) === 1 && $incData['messages'][0]['body'] === $newBody && $incData['channel_changed'] === false, 'poll after_id returns only new messages');

// Workspace UI has opt-in auto-refresh (OFF by default) and zero unsafe innerHTML APIs
$chHtml = hit('d', $d."?channel={$ch1}");
check(str_contains($chHtml, 'id="poll-refresh"') && str_contains($chHtml, 'id="poll-auto"') && ! preg_match('/id="poll-auto"[^>]*checked/', $chHtml), 'poll auto-refresh checkbox defaults to OFF');
check(! preg_match('/\b(innerHTML|outerHTML|insertAdjacentHTML|document\.write)\b/', $chHtml), 'workspace JS uses safe DOM APIs without innerHTML');

// Reinstate local attachment for C4 integrity tests
hit('a', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $localAttId, 'user' => $users['d']->id, 'reinstate' => 1], 302);

// =========================================================================
// C4: local_upload SHA-256 integrity, LIKE wildcard escaping, audit viewer
// =========================================================================
$attRow = DB::table('dsc_message_attachments')->where('id', $localAttId)->first();
check(hit('d', $d."/attachments/{$localAttId}") === 'MOD-FILE-OK', 'intact local_upload downloads normally');
$dlCache = (string) $lastResponse->headers->get('Cache-Control');
check(str_contains($dlCache, 'no-store') && str_contains($dlCache, 'private') && $lastResponse->headers->get('X-Content-Type-Options') === 'nosniff', 'local_upload sets security headers');

// Tamper file on disk -> 409 + audit log
Storage::disk('local')->put($attRow->storage_path, 'TAMPERED-CONTENT');
$tamperOut = hit('d', $d."/attachments/{$localAttId}", null, 409);
check(! str_contains((string) $tamperOut, 'TAMPERED-CONTENT'), 'tampered file content is never served');
check(DB::table('dsc_audit_logs')->where(['entity_type' => 'attachment', 'entity_id' => $localAttId, 'action' => 'attachment_integrity_failed'])->exists(), 'sha256 mismatch records audit log');

// Missing file on disk -> 404
Storage::disk('local')->delete($attRow->storage_path);
hit('d', $d."/attachments/{$localAttId}", null, 404);

// SQL LIKE wildcard escaping (%, _, !) in both scope=channel and scope=all
hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'Đạt 100% chỉ tiêu'], 302);
hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'Đạt 1000 chỉ tiêu'], 302);
hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'Mã code_ok hợp lệ'], 302);
hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'Mã codexok sai'], 302);
hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'Ký tự x!y chuẩn'], 302);
hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'Ký tự xy sai'], 302);

foreach (["channel={$ch1}&scope=channel", 'scope=all'] as $qs) {
    $pctHtml = hit('d', $d."?{$qs}&q=".urlencode('100%'));
    check(str_contains($pctHtml, 'Đạt 100% chỉ tiêu') && ! str_contains($pctHtml, 'Đạt 1000 chỉ tiêu'), "LIKE % escaped ({$qs})");

    $undHtml = hit('d', $d."?{$qs}&q=".urlencode('code_ok'));
    check(str_contains($undHtml, 'Mã code_ok hợp lệ') && ! str_contains($undHtml, 'Mã codexok sai'), "LIKE _ escaped ({$qs})");

    $escHtml = hit('d', $d."?{$qs}&q=".urlencode('x!y'));
    check(str_contains($escHtml, 'Ký tự x!y chuẩn') && ! str_contains($escHtml, 'Ký tự xy sai'), "LIKE ! escaped ({$qs})");
}

// Owner-only audit viewer
$ownerHtml = hit('a', $d."?channel={$ch1}");
check(str_contains($ownerHtml, 'Nhật ký kênh (chỉ chủ kênh)') && str_contains($ownerHtml, 'update_channel') && str_contains($ownerHtml, 'attachment_integrity_failed'), 'owner sees channel audit log viewer');
$modHtml = hit('b', $d."?channel={$ch1}");
check(! str_contains($modHtml, 'Nhật ký kênh (chỉ chủ kênh)') && ! str_contains($modHtml, 'attachment_integrity_failed'), 'moderator cannot see audit log viewer');
$memHtml = hit('d', $d."?channel={$ch1}");
check(! str_contains($memHtml, 'Nhật ký kênh (chỉ chủ kênh)') && ! str_contains($memHtml, 'attachment_integrity_failed'), 'regular member cannot see audit log viewer');

echo "PASS $n\n";
