<?php

// php tests/discuss_core.php <ERP root>. Runs on SQLite in-memory only.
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
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Documents\Contracts\DocumentAccessContract;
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
$_ENV['CACHE_PREFIX'] = $_SERVER['CACHE_PREFIX'] = 'dd_dsc_core_';
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://127.0.0.1:8080/'));
$kernel->bootstrap();
config([
    'database.default' => 'dd_dsc_core',
    'database.connections.dd_dsc_core' => [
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
$dir = storage_path('framework/testing/dd-dsc-'.Str::random(10));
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
foreach (['a', 'b', 'c', 'd'] as $id) {
    $u = User::create(['email' => "$id@example.test", 'name' => "User $id", 'password' => Str::random(32)]);
    if ($id === 'a') {
        $u->givePermissionTo(['access Discuss', 'access Documents']);
    }
    if ($id === 'b') {
        $role = Role::create(['name' => 'demo.dsc', 'guard_name' => 'web']);
        $role->syncPermissions(['access Discuss', 'access Documents']);
        $u->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
    if ($id === 'd') {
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
function hit(?string $who, string $url, ?array $post = null, int|string $code = 200, array $files = []): ?string
{
    global $kernel, $users, $lastResponse;
    Auth::forgetGuards();
    if ($who) {
        Auth::setUser($users[$who]);
    }
    $r = Request::create('http://127.0.0.1:8080'.$url, $post === null ? 'GET' : 'POST', $post ?? [], [], $files, ['HTTP_ACCEPT' => 'text/html']);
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
// Migration rollback & re-apply check for S3 muted_at migration
// =========================================================================
$muteMigration = require $root.'/Modules/Discuss/Database/Migrations/2026_12_29_100001_add_muted_at_to_dsc_channel_members.php';
check(Schema::hasColumn('dsc_channel_members', 'muted_at'), 'muted_at column present after migrate');

// Seed channel 1 & member row to verify down() preserves existing rows
hit('a', $d.'/channels', ['name' => 'Kênh Một'], 302);
$ch1 = (int) DB::table('dsc_channels')->value('id');
$memberCountBefore = DB::table('dsc_channel_members')->count();
$muteMigration->down();
check(! Schema::hasColumn('dsc_channel_members', 'muted_at'), 'muted_at dropped on down()');
check(DB::table('dsc_channel_members')->count() === $memberCountBefore, 'existing channel_members preserved on down()');
$muteMigration->up();
check(Schema::hasColumn('dsc_channel_members', 'muted_at'), 'muted_at restored on up()');
check(DB::table('dsc_channel_members')->count() === $memberCountBefore, 'existing channel_members preserved on up()');

// =========================================================================
// S4: Optimistic locking row_version on members & archive
// =========================================================================
$rv0 = (int) DB::table('dsc_channels')->where('id', $ch1)->value('row_version');
hit('a', $d.'/members', ['channel' => $ch1, 'email' => 'b@example.test', 'row_version' => $rv0], 302);
$rv1 = (int) DB::table('dsc_channels')->where('id', $ch1)->value('row_version');
check($rv1 === $rv0 + 1, 'row_version incremented on member invite');
hit('a', $d.'/members', ['channel' => $ch1, 'email' => 'd@example.test', 'row_version' => $rv0], 409);
hit('a', $d.'/members', ['channel' => $ch1, 'remove' => $users['b']->id, 'row_version' => $rv0], 409);
hit('a', $d.'/archive', ['channel' => $ch1, 'archived' => 1, 'row_version' => $rv0], 409);
hit('a', $d.'/archive', ['channel' => $ch1, 'archived' => 1, 'row_version' => $rv1], 302);
$rv2 = (int) DB::table('dsc_channels')->where('id', $ch1)->value('row_version');
check($rv2 === $rv1 + 1, 'row_version incremented on archive');

// Archive duplicate click does not bump row_version or duplicate archive notification
$archiveNtfCount = DB::table('dsc_notifications')->where(['channel_id' => $ch1, 'kind' => 'archive'])->count();
check($archiveNtfCount === 1, 'archive notification created once for active member b');
check(DB::table('dsc_notifications')->where(['channel_id' => $ch1, 'kind' => 'archive', 'user_id' => $users['a']->id])->count() === 0, 'actor excluded from archive notification');
$expectedEventKey = "archive:{$ch1}:{$rv2}:{$users['b']->id}";
check(DB::table('dsc_notifications')->where('event_key', $expectedEventKey)->exists(), 'archive event_key matches archive:{ch}:{rv}:{user}');
hit('a', $d.'/archive', ['channel' => $ch1, 'archived' => 1, 'row_version' => $rv2], 302);
check(DB::table('dsc_notifications')->where(['channel_id' => $ch1, 'kind' => 'archive'])->count() === 1, 're-posting same archive state does not duplicate notification');
check((int) DB::table('dsc_channels')->where('id', $ch1)->value('row_version') === $rv2, 're-posting same archive state keeps row_version');

// Reopen channel
hit('a', $d.'/archive', ['channel' => $ch1, 'archived' => 0, 'row_version' => $rv2], 302);
$rv3 = (int) DB::table('dsc_channels')->where('id', $ch1)->value('row_version');
check($rv3 === $rv2 + 1, 'row_version incremented on reopen');

// Mark read clears archive notification
$bCh1View = hit('b', $d."?channel={$ch1}");
check(str_contains($bCh1View, 'Thông báo lưu trữ kênh'), 'archive notification alert visible to b');
hit('b', $d.'/read', ['channel' => $ch1], 302);
$bCh1AfterRead = hit('b', $d."?channel={$ch1}");
check(! str_contains($bCh1AfterRead, 'Thông báo lưu trữ kênh'), 'archive notification cleared after read');

// =========================================================================
// S3: Mute toggle, muted notifications excluded from badge/unread
// =========================================================================
hit('d', $d.'/mute', ['channel' => $ch1, 'muted' => 1], 404);
hit('b', $d.'/mute', ['channel' => $ch1, 'muted' => 1], 302);
$bMutedAt = DB::table('dsc_channel_members')->where(['channel_id' => $ch1, 'user_id' => $users['b']->id])->value('muted_at');
check($bMutedAt !== null, 'muted_at set for b');
check(DB::table('dsc_audit_logs')->where(['entity_id' => $ch1, 'action' => 'mute', 'actor_id' => $users['b']->id])->exists(), 'mute audit logged');

hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'Ping lúc tắt nhắc', 'mention' => $users['b']->id], 302);
$mutedNtf = DB::table('dsc_notifications')->where(['channel_id' => $ch1, 'user_id' => $users['b']->id, 'kind' => 'mention'])->latest('id')->first();
check($mutedNtf !== null && (bool) $mutedNtf->muted === true, 'muted notification row still stored for traceability');
$bMutedView = hit('b', $d."?channel={$ch1}");
check(! str_contains($bMutedView, 'Đã nhắc đến bạn') && ! str_contains($bMutedView, 'Đánh dấu đã đọc'), 'muted notification excluded from badge and unread');

// Unmute and mention again
hit('b', $d.'/mute', ['channel' => $ch1, 'muted' => 0], 302);
hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'Ping lúc bật nhắc', 'mention' => $users['b']->id], 302);
$unmutedView = hit('b', $d."?channel={$ch1}");
check(str_contains($unmutedView, 'Đã nhắc đến bạn') && str_contains($unmutedView, 'Đánh dấu đã đọc · 1'), 'unmuted notification counts in badge and unread');
hit('b', $d.'/read', ['channel' => $ch1], 302);

// =========================================================================
// S2: Per-member attachment revocation & reinstate (local_upload)
// =========================================================================
hit('a', $d.'/messages', [
    'channel' => $ch1,
    'request_id' => (string) Str::uuid(),
    'body' => 'Tệp cục bộ',
], 302, ['attachment' => fileData('local-secret.txt', 'secret-local-body')]);
$localAttId = (int) DB::table('dsc_message_attachments')->where('original_name', 'local-secret.txt')->value('id');
check($localAttId > 0, 'local attachment created');
check(hit('b', $d."/attachments/{$localAttId}") === 'secret-local-body', 'b downloads local attachment before revoke');

// Regular member b cannot revoke a's upload
hit('b', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $localAttId, 'user' => $users['a']->id, 'reason' => 'Trái quyền'], 403);
// Outsider c blocked by permission middleware; Discuss user d (non-member) gets 404
hit('c', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $localAttId, 'user' => $users['b']->id], 403);
hit('d', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $localAttId, 'user' => $users['b']->id], 404);
// Target user not in channel rejected
hit('a', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $localAttId, 'user' => $users['d']->id, 'reason' => 'Không thuộc kênh'], 'invalid');

// Owner/uploader a revokes b
hit('a', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $localAttId, 'user' => $users['b']->id, 'reason' => 'Hết hiệu lực'], 302);
$revRow = DB::table('dsc_attachment_revocations')->where(['attachment_id' => $localAttId, 'user_id' => $users['b']->id])->first();
check($revRow && $revRow->revoked_at !== null && $revRow->reinstated_at === null && $revRow->reason === 'Hết hiệu lực', 'revocation record persisted');
check(DB::table('dsc_audit_logs')->where(['entity_type' => 'attachment', 'entity_id' => $localAttId, 'action' => 'attachment_revoke', 'reason' => 'Hết hiệu lực'])->exists(), 'attachment_revoke audit persisted');
hit('b', $d."/attachments/{$localAttId}", null, 404);
check(str_contains(hit('b', $d."?channel={$ch1}"), 'Tệp đã bị thu hồi quyền truy cập'), 'revoked state shown to b');

// Reinstate b
hit('a', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $localAttId, 'user' => $users['b']->id, 'reinstate' => 1, 'reason' => 'Cho tải lại'], 302);
$revRow2 = DB::table('dsc_attachment_revocations')->where(['attachment_id' => $localAttId, 'user_id' => $users['b']->id])->first();
check($revRow2 && $revRow2->reinstated_at !== null, 'reinstated_at recorded');
check(DB::table('dsc_audit_logs')->where(['entity_type' => 'attachment', 'entity_id' => $localAttId, 'action' => 'attachment_reinstate'])->exists(), 'attachment_reinstate audit persisted');
check(hit('b', $d."/attachments/{$localAttId}") === 'secret-local-body', 'b downloads local attachment after reinstate');

// Uploader (non-owner) b can revoke their own uploaded attachment
hit('b', $d.'/messages', [
    'channel' => $ch1,
    'request_id' => (string) Str::uuid(),
    'body' => 'Tệp của B',
], 302, ['attachment' => fileData('b-file.txt', 'b-owned-content')]);
$bAttId = (int) DB::table('dsc_message_attachments')->where('original_name', 'b-file.txt')->value('id');
hit('b', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $bAttId, 'user' => $users['a']->id, 'reason' => 'B tự thu hồi'], 302);
hit('a', $d."/attachments/{$bAttId}", null, 404);
hit('b', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $bAttId, 'user' => $users['a']->id, 'reinstate' => 1], 302);
check(hit('a', $d."/attachments/{$bAttId}") === 'b-owned-content', 'a downloads b upload after reinstate');

// =========================================================================
// S1: Attach Documents via DocumentAccessContract (end-to-end)
// =========================================================================
hit('a', $f.'/folders', ['name' => 'Thư mục mật'], 302);
$folderId = (int) DB::table('doc_folders')->value('id');
hit('a', $f.'/upload', [
    'title' => 'Báo cáo mật Q4',
    'folder' => $folderId,
    'request_id' => (string) Str::uuid(),
], 302, ['file' => fileData('secret-q4.txt', 'DOC-CONTENT-V1')]);
$docRow = DB::table('doc_documents')->first();
$docId = (int) $docRow->id;
$docCode = (string) $docRow->code;
check($docId > 0 && $docCode !== '', 'real document created via Documents HTTP route');

// document_version without document_code rejected
hit('a', $d.'/messages', [
    'channel' => $ch1,
    'request_id' => (string) Str::uuid(),
    'body' => 'Thiếu mã',
    'document_version' => 1,
], 'invalid');

// b without download permission cannot attach a's document
hit('b', $d.'/messages', [
    'channel' => $ch1,
    'request_id' => (string) Str::uuid(),
    'body' => 'Cố đính kèm trái phép',
    'document_code' => $docCode,
], 'invalid');

// a attaches document (version omitted -> resolves & pins current version 1)
$docAttachReq = (string) Str::uuid();
$docAttachPayload = [
    'channel' => $ch1,
    'request_id' => $docAttachReq,
    'body' => 'Mời xem báo cáo',
    'document_code' => $docCode,
];
hit('a', $d.'/messages', $docAttachPayload, 302);
hit('a', $d.'/messages', $docAttachPayload, 302); // idempotent retry
$docAtts = DB::table('dsc_message_attachments')->where('source_type', 'documents_ref')->get();
check($docAtts->count() === 1, 'idempotent documents_ref attach creates single row');
$docAtt = $docAtts->first();
check(
    $docAtt->ext_module === 'documents'
    && $docAtt->ext_record_id === $docCode
    && $docAtt->ext_version_id === '1'
    && $docAtt->original_name === 'secret-q4.txt',
    'documents_ref pinned to resolved version 1 with filename'
);
check(DB::table('doc_permissions')->where('subject_id', (string) $users['b']->id)->count() === 0, 'attaching doc does NOT grant permission to channel members');

// Different document_code with same request_id returns 409
hit('a', $d.'/messages', [
    'channel' => $ch1,
    'request_id' => $docAttachReq,
    'body' => 'Mời xem báo cáo',
    'document_code' => 'OTHER-CODE',
], 409);

// b has no doc permission: sees "Tài liệu bị giới hạn", no filename/title leak, download returns 403
$bRestrictedView = hit('b', $d."?channel={$ch1}");
check(str_contains($bRestrictedView, 'Tài liệu bị giới hạn'), 'b sees restricted label for unauthorized doc');
check(! str_contains($bRestrictedView, 'secret-q4.txt') && ! str_contains($bRestrictedView, 'Báo cáo mật Q4'), 'restricted doc title/filename NOT leaked to b');
hit('b', $d."/attachments/{$docAtt->id}", null, 403);

// a shares document with b -> b sees name and downloads v1 with security headers
hit('a', $f.'/access', ['document' => $docId, 'email' => 'b@example.test'], 302);
$bAllowedView = hit('b', $d."?channel={$ch1}");
check(str_contains($bAllowedView, 'Báo cáo mật Q4') && str_contains($bAllowedView, 'secret-q4.txt'), 'b sees doc title and filename once shared');
$downloadedV1 = hit('b', $d."/attachments/{$docAtt->id}");
check($downloadedV1 === 'DOC-CONTENT-V1', 'b downloads shared doc content');
check(str_contains((string) $lastResponse->headers->get('Cache-Control'), 'no-store') && str_contains((string) $lastResponse->headers->get('Cache-Control'), 'private'), 'documents_ref download sets Cache-Control private, no-store');
check($lastResponse->headers->get('X-Content-Type-Options') === 'nosniff', 'documents_ref download sets X-Content-Type-Options nosniff');

// Upload v2 on Documents -> pinned Discuss attachment still downloads v1
hit('a', $f.'/upload', ['document' => $docId, 'request_id' => (string) Str::uuid(), 'note' => 'V2'], 302, ['file' => fileData('secret-q4-v2.txt', 'DOC-CONTENT-V2')]);
check(hit('b', $d."/attachments/{$docAtt->id}") === 'DOC-CONTENT-V1', 'pinned Discuss attachment still serves v1 after v2 uploaded');

// Per-member attachment revocation on documents_ref overrides doc permission
hit('a', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $docAtt->id, 'user' => $users['b']->id, 'reason' => 'Chặn trong kênh'], 302);
hit('b', $d."/attachments/{$docAtt->id}", null, 403);
check(str_contains(hit('b', $d."?channel={$ch1}"), 'Tài liệu bị giới hạn'), 'revoked documents_ref shows restricted to b');
hit('a', $d.'/attachments/revoke', ['channel' => $ch1, 'attachment' => $docAtt->id, 'user' => $users['b']->id, 'reinstate' => 1], 302);
check(hit('b', $d."/attachments/{$docAtt->id}") === 'DOC-CONTENT-V1', 'reinstated documents_ref downloads again for b');

// Revoking doc share -> 403 and restricted label again
hit('a', $f.'/access', ['document' => $docId, 'revoke' => $users['b']->id], 302);
hit('b', $d."/attachments/{$docAtt->id}", null, 403);
check(str_contains(hit('b', $d."?channel={$ch1}"), 'Tài liệu bị giới hạn'), 'doc share revoke hides metadata in Discuss');

// View-only permission (no download): can see label, cannot download (403), cannot attach
DB::table('doc_permissions')->updateOrInsert(
    [
        'resource_type' => 'document',
        'resource_id' => $docId,
        'subject_type' => 'user',
        'subject_id' => (string) $users['b']->id,
    ],
    [
        'actions_json' => json_encode(['view']),
        'granted_by' => $users['a']->id,
        'revoked_at' => null,
        'updated_at' => now(),
    ]
);
$bViewOnlyHtml = hit('b', $d."?channel={$ch1}");
check(str_contains($bViewOnlyHtml, 'Báo cáo mật Q4') && str_contains($bViewOnlyHtml, 'chỉ xem'), 'view-only member sees label without download link');
hit('b', $d."/attachments/{$docAtt->id}", null, 403);
hit('b', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'Không được attach', 'document_code' => $docCode], 'invalid');
DB::table('doc_permissions')->where(['resource_id' => $docId, 'subject_id' => (string) $users['b']->id])->delete();

// Re-share full access, then archive document -> 403
hit('a', $f.'/access', ['document' => $docId, 'email' => 'b@example.test'], 302);
hit('a', $f.'/archive', ['document' => $docId, 'archived' => 1], 302);
hit('b', $d."/attachments/{$docAtt->id}", null, 403);
hit('a', $d."/attachments/{$docAtt->id}", null, 403);

// Reopen archive: previous share grants stay revoked until explicitly re-shared; then trash document -> 403
hit('a', $f.'/archive', ['document' => $docId, 'archived' => 0], 302);
check(hit('a', $d."/attachments/{$docAtt->id}") === 'DOC-CONTENT-V1', 'owner downloads doc again after unarchive');
hit('b', $d."/attachments/{$docAtt->id}", null, 403);
hit('a', $f.'/access', ['document' => $docId, 'email' => 'b@example.test'], 302);
check(hit('b', $d."/attachments/{$docAtt->id}") === 'DOC-CONTENT-V1', 'b downloads doc after re-share post-unarchive');
hit('a', $f.'/trash', ['document' => $docId, 'reason' => 'Test trash'], 302);
hit('b', $d."/attachments/{$docAtt->id}", null, 403);
hit('a', $d."/attachments/{$docAtt->id}", null, 403);
hit('a', $f.'/restore', ['document' => $docId], 302);

// Module Documents disabled -> attach rejected, download 403, label restricted
DB::table('system_modules')->where('code', 'Documents')->update(['enabled' => false]);
hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'Khi tắt module', 'document_code' => $docCode], 'invalid');
hit('b', $d."/attachments/{$docAtt->id}", null, 403);
check(str_contains(hit('b', $d."?channel={$ch1}"), 'Tài liệu bị giới hạn'), 'disabled Documents module hides doc metadata');
DB::table('system_modules')->where('code', 'Documents')->update(['enabled' => true]);

// Unbound DocumentAccessContract -> attach rejected cleanly
$savedBinding = $app->make(DocumentAccessContract::class);
$app->offsetUnset(DocumentAccessContract::class);
hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'Unbound', 'document_code' => $docCode], 'invalid');
$app->instance(DocumentAccessContract::class, $savedBinding);

// =========================================================================
// S5: History search scope=all, excludes retracted/deleted/left channels
// =========================================================================
// Cross-channel revoke mismatch -> 404
hit('a', $d.'/channels', ['name' => 'Kênh Hai'], 302);
$ch2 = (int) DB::table('dsc_channels')->where('name', 'Kênh Hai')->value('id');
hit('a', $d.'/members', ['channel' => $ch2, 'email' => 'b@example.test'], 302);
hit('a', $d.'/attachments/revoke', ['channel' => $ch2, 'attachment' => $localAttId, 'user' => $users['b']->id], 404);

hit('a', $d.'/channels', ['name' => 'Kênh Bí Mật Của A'], 302);
$ch3 = (int) DB::table('dsc_channels')->where('name', 'Kênh Bí Mật Của A')->value('id');

hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'TỪKHÓA-C1 hiển thị <script>alert(1)</script>'], 302);
hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'TỪKHÓA-THUHỒI đã rút'], 302);
$retractId = (int) DB::table('dsc_messages')->where('body', 'like', '%TỪKHÓA-THUHỒI%')->value('id');
hit('a', $d.'/revise', ['channel' => $ch1, 'message' => $retractId, 'revision' => 1, 'retract' => 1], 302);

hit('a', $d.'/messages', ['channel' => $ch1, 'request_id' => (string) Str::uuid(), 'body' => 'TỪKHÓA-ĐÃXÓA mềm'], 302);
$deletedId = (int) DB::table('dsc_messages')->where('body', 'like', '%TỪKHÓA-ĐÃXÓA%')->value('id');
DB::table('dsc_messages')->where('id', $deletedId)->update(['deleted_at' => now()]);

hit('a', $d.'/messages', ['channel' => $ch2, 'request_id' => (string) Str::uuid(), 'body' => 'TỪKHÓA-C2 kênh lưu trữ'], 302);
hit('a', $d.'/archive', ['channel' => $ch2, 'archived' => 1], 302);
hit('a', $d.'/messages', ['channel' => $ch2, 'request_id' => (string) Str::uuid(), 'body' => 'Không gửi được khi lưu trữ'], 409);

hit('a', $d.'/messages', ['channel' => $ch3, 'request_id' => (string) Str::uuid(), 'body' => 'TỪKHÓA-C3 riêng của A'], 302);

$allSearchHtml = hit('b', $d.'?scope=all&q='.urlencode('TỪKHÓA-'));
check(str_contains($allSearchHtml, 'TỪKHÓA-C1') && str_contains($allSearchHtml, 'TỪKHÓA-C2'), 'scope=all returns matches across joined channels including archived');
check(str_contains($allSearchHtml, 'Kênh Một') && str_contains($allSearchHtml, 'Kênh Hai'), 'scope=all shows channel names');
check(str_contains($allSearchHtml, "?channel={$ch2}#m"), 'scope=all links to exact channel and message');
check(! str_contains($allSearchHtml, 'TỪKHÓA-C3'), 'scope=all hides messages from channels user is not in');
check(! str_contains($allSearchHtml, 'TỪKHÓA-THUHỒI'), 'scope=all excludes retracted messages');
check(! str_contains($allSearchHtml, 'TỪKHÓA-ĐÃXÓA'), 'scope=all excludes soft-deleted messages');
check(! str_contains($allSearchHtml, '<script>alert(1)</script>'), 'scope=all escapes XSS in message body');
check(! str_contains($allSearchHtml, 'Kênh đang lưu trữ. Chỉ chủ kênh có thể mở lại.'), 'scope=all does not render archived composer banner');

// Single-channel search also excludes retracted & soft-deleted messages
$ch1SearchHtml = hit('b', $d."?channel={$ch1}&q=".urlencode('TỪKHÓA-'));
check(str_contains($ch1SearchHtml, 'TỪKHÓA-C1') && ! str_contains($ch1SearchHtml, 'TỪKHÓA-THUHỒI') && ! str_contains($ch1SearchHtml, 'TỪKHÓA-ĐÃXÓA'), 'channel search excludes retracted and soft-deleted messages');

// Removing b from channel 1 hides channel 1 from scope=all and notifications
hit('a', $d.'/members', ['channel' => $ch1, 'remove' => $users['b']->id], 302);
$afterRemoveSearch = hit('b', $d.'?scope=all&q='.urlencode('TỪKHÓA-'));
check(! str_contains($afterRemoveSearch, 'TỪKHÓA-C1') && str_contains($afterRemoveSearch, 'TỪKHÓA-C2'), 'removed member cannot see left channel in scope=all');
hit('b', $d."?channel={$ch1}", null, 404);
check(! str_contains($afterRemoveSearch, 'Kênh Một'), 'left channel preview/name not leaked in workspace');

echo "PASS $n\n";
