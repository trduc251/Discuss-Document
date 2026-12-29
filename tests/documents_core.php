<?php

// php tests/documents_core.php <ERP root>
// Core business flow tests for Modules/Documents (D1..D5) on SQLite in-memory.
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
use Modules\Documents\Contracts\DocumentAccessContract;
use Modules\Documents\Jobs\RenderText;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\Folder;
use Modules\Documents\Models\Permission;
use Modules\Documents\Models\ShareLink;
use Modules\Documents\Services\DocumentAccessService;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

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
$_ENV['CACHE_PREFIX'] = $_SERVER['CACHE_PREFIX'] = 'doc_core_';
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://127.0.0.1:8080/'));
$kernel->bootstrap();
config([
    'database.default' => 'doc_core',
    'database.connections.doc_core' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
    'queue.default' => 'sync',
    'cache.default' => 'array',
    'session.driver' => 'array',
    'app.debug' => false,
    'hashing.bcrypt.rounds' => 4,
]);
if (DB::connection()->getDatabaseName() !== ':memory:' || ! $app->environment('testing')) {
    throw new LogicException('Unsafe test DB');
}
$dir = storage_path('framework/testing/doc-core-'.Str::random(10));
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
foreach (['a', 'b', 'c'] as $id) {
    $u = User::create(['email' => "$id@example.test", 'name' => "User $id", 'password' => Str::random(32)]);
    if ($id === 'a') {
        $u->givePermissionTo(['access Discuss', 'access Documents']);
    }
    if ($id === 'b') {
        $role = Role::create(['name' => 'doc.core.member', 'guard_name' => 'web']);
        $role->syncPermissions(['access Discuss', 'access Documents']);
        $u->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
    $users[$id] = $u;
}

$n = 0;
function check($ok, string $label): void
{
    global $n;
    if (! $ok) {
        throw new Exception("FAIL $label");
    }
    echo ++$n." OK $label\n";
}

function hit(?string $who, string $url, ?array $post = null, int|string $code = 200, array $files = []): ?string
{
    global $kernel, $users;
    Auth::forgetGuards();
    if ($who) {
        Auth::setUser($users[$who]);
    }
    $r = Request::create('http://127.0.0.1:8080'.$url, $post === null ? 'GET' : 'POST', $post ?? [], [], $files, ['HTTP_ACCEPT' => 'text/html']);
    $res = $kernel->handle($r);
    $kernel->terminate($r, $res);
    $exception = $res->exception ?? null;
    if ($code === 'invalid' && $res->getStatusCode() === 302 && $exception instanceof ValidationException) {
        check(true, "rejected invalid $url");

        return null;
    }
    if ($res->getStatusCode() !== $code || ($code === 302 && $who && $exception)) {
        if ($exception instanceof ValidationException) {
            echo json_encode($exception->errors(), JSON_UNESCAPED_UNICODE)."\n";
        }
        if ($exception) {
            throw $exception;
        }
        throw new Exception('Unexpected '.$res->getStatusCode()." (expected $code) for $url");
    }
    check(true, ($who ?? 'guest')." $url $code");

    return $res->getContent();
}

function fileData(string $content, string $name = 'notes.txt'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

$f = '/modules/documents';
/** @var DocumentAccessContract $contract */
$contract = app(DocumentAccessContract::class);
check($contract instanceof DocumentAccessService, 'contract bound to DocumentAccessService');
check($contract === app(DocumentAccessService::class), 'contract and service share singleton');

// ------------------------------------------------------------------
// 1. Folder tree defaults, sharing, inheritance, break & restricted
// ------------------------------------------------------------------
hit('a', $f.'/folders', ['name' => 'RootShared'], 302);
hit('a', $f.'/folders', ['name' => 'ChildInherit', 'parent' => 1], 302);
hit('a', $f.'/folders', ['name' => 'ChildBreak', 'parent' => 2], 302);
hit('a', $f.'/folders', ['name' => 'GrandAfterBreak', 'parent' => 3], 302);
hit('a', $f.'/folders', ['name' => 'RootPrivate'], 302);

$fRoot = Folder::findOrFail(1);
$fChild = Folder::findOrFail(2);
$fBreak = Folder::findOrFail(3);
$fGrand = Folder::findOrFail(4);
$fPrivate = Folder::findOrFail(5);

check($fRoot->inherit_acl === false, 'root folder default inherit_acl=false');
check($fChild->inherit_acl === true, 'child folder default inherit_acl=true');
$fBreak->forceFill(['inherit_acl' => false])->save();

// Upload docs
hit('a', $f.'/upload', ['title' => 'DocInRoot', 'folder' => 1, 'request_id' => (string) Str::uuid()], 302, ['file' => fileData('Root <script>alert(1)</script>')]);
hit('a', $f.'/upload', ['title' => 'DocInChild', 'folder' => 2, 'request_id' => (string) Str::uuid()], 302, ['file' => fileData('Child v1')]);
hit('a', $f.'/upload', ['title' => 'DocInBreak', 'folder' => 3, 'request_id' => (string) Str::uuid()], 302, ['file' => fileData('Break v1')]);
hit('a', $f.'/upload', ['title' => 'DocInGrand', 'folder' => 4, 'request_id' => (string) Str::uuid()], 302, ['file' => fileData('Grand v1')]);
hit('a', $f.'/upload', ['title' => 'DocRestricted', 'folder' => 2, 'request_id' => (string) Str::uuid()], 302, ['file' => fileData('Restricted v1')]);
hit('a', $f.'/upload', ['title' => 'DocPrivate', 'folder' => 5, 'request_id' => (string) Str::uuid()], 302, ['file' => fileData('Private v1')]);

$docRoot = Document::findOrFail(1);
$docChild = Document::findOrFail(2);
$docBreak = Document::findOrFail(3);
$docGrand = Document::findOrFail(4);
$docRestricted = Document::findOrFail(5);
$docPrivate = Document::findOrFail(6);

check($docRoot->visibility->value === 'inherit', 'new upload default visibility=inherit');
$docRestricted->forceFill(['visibility' => 'restricted'])->save();

// Invalid folder shares: user without access Documents, or self, or non-owner
hit('a', $f.'/folders/access', ['folder' => 1, 'email' => 'c@example.test'], 'invalid');
hit('a', $f.'/folders/access', ['folder' => 1, 'email' => 'a@example.test'], 'invalid');
hit('b', $f.'/folders/access', ['folder' => 1, 'email' => 'b@example.test'], 404);

// Share RootShared with user B
hit('a', $f.'/folders/access', ['folder' => 1, 'email' => 'b@example.test'], 302);
check(Permission::where(['resource_type' => 'folder', 'resource_id' => 1, 'subject_id' => (string) $users['b']->id])->whereNull('revoked_at')->exists(), 'folder permission persisted');

// B sees RootShared and ChildInherit docs, NOT Break/Grand/Restricted/Private
$bShared = hit('b', $f.'?scope=shared');
check(str_contains($bShared, 'DocInRoot') && str_contains($bShared, 'DocInChild'), 'scope=shared lists folder-inherited docs');
check(! str_contains($bShared, 'DocInBreak') && ! str_contains($bShared, 'DocInGrand'), 'inherit_acl=false blocks ancestor grant');
check(! str_contains($bShared, 'DocRestricted'), 'restricted doc ignores folder grant');
check(! str_contains($bShared, 'DocPrivate'), 'private doc not visible');

// B can browse shared folder read-only, sees DocInChild, not DocRestricted
$bFolder2 = hit('b', $f.'?folder=2');
check(str_contains($bFolder2, 'DocInChild') && ! str_contains($bFolder2, 'DocRestricted'), 'shared folder browsing respects restricted visibility');
check(! str_contains($bFolder2, 'Tải tài liệu mới'), 'shared folder is read-only (no upload form)');
hit('b', $f.'/upload', ['title' => 'Hack', 'folder' => 2, 'request_id' => (string) Str::uuid()], 404, ['file' => fileData('x')]);

// Preview escape + download allowed for inherited, denied for restricted/break/private
$bDoc1 = hit('b', $f.'?document=1');
check(! str_contains($bDoc1, '<script>alert(1)'), 'preview escapes script tag for shared viewer');
hit('b', $f.'/versions/1', null, 200);
hit('b', $f.'/versions/2', null, 200);
hit('b', $f.'?document=3', null, 404);
hit('b', $f.'?document=4', null, 404);
hit('b', $f.'?document=5', null, 404);
hit('b', $f.'/versions/5', null, 404); // IDOR attempt on restricted doc
hit('b', $f.'/versions/6', null, 404); // IDOR attempt on private doc

// Direct grant on ChildBreak makes Break + Grand visible to B (stops after ChildBreak, does not leak upward)
hit('a', $f.'/folders/access', ['folder' => 3, 'email' => 'b@example.test'], 302);
hit('b', $f.'?document=3', null, 200);
hit('b', $f.'?document=4', null, 200);
hit('a', $f.'/folders/access', ['folder' => 3, 'revoke' => $users['b']->id], 302);
hit('b', $f.'?document=3', null, 404);
hit('b', $f.'?document=4', null, 404);

// Direct doc grant on restricted doc works independently of folder grant
hit('a', $f.'/access', ['document' => 5, 'email' => 'b@example.test'], 302);
hit('b', $f.'?document=5', null, 200);
hit('a', $f.'/access', ['document' => 5, 'revoke' => $users['b']->id], 302);
hit('b', $f.'?document=5', null, 404);

// ------------------------------------------------------------------
// 2. DocumentAccessContract (describe / locateFile / archived / trashed / disabled)
// ------------------------------------------------------------------
$aId = (int) $users['a']->id;
$bId = (int) $users['b']->id;
$cId = (int) $users['c']->id;

// Upload v2 on DocInRoot
hit('a', $f.'/upload', ['document' => 1, 'request_id' => (string) Str::uuid(), 'note' => 'v2'], 302, ['file' => fileData('Root v2', 'root-v2.txt')]);
$docRoot->refresh();
$descOwner = $contract->describe($aId, $docRoot->code, null);
check($descOwner === ['code' => $docRoot->code, 'title' => 'DocInRoot', 'version_no' => 2, 'filename' => 'root-v2.txt'], 'contract describe resolves current version');
$descV1 = $contract->describe($bId, $docRoot->code, 1);
check($descV1 !== null && $descV1['version_no'] === 1, 'contract describe supports explicit versionNo via folder grant');
check($contract->canViewVersion($bId, $docRoot->code, 2) && $contract->canDownloadVersion($bId, $docRoot->code, 2), 'contract canView/canDownload via folder grant');
$loc = $contract->locateFile($bId, $docRoot->code, null);
check($loc !== null && array_keys($loc) === ['path', 'filename', 'mime'] && $loc['filename'] === 'root-v2.txt', 'contract locateFile returns disk metadata');
check($contract->describe($bId, $docRestricted->code) === null && $contract->locateFile($bId, $docRestricted->code) === null, 'contract denies restricted doc via folder grant');
check($contract->describe($cId, $docRoot->code) === null && $contract->locateFile($cId, $docRoot->code) === null, 'contract denies unauthorized user');
check($contract->describe($aId, 'nonexistent-code') === null && $contract->describe($aId, $docRoot->code, 999) === null, 'contract returns null for missing code/version');

// Non-stored version cannot be downloaded / located
$vNonStored = DocumentVersion::where('document_id', $docRoot->id)->where('version_no', 1)->firstOrFail();
$vNonStored->forceFill(['storage_status' => 'receiving'])->save();
check($contract->canDownloadVersion($aId, $docRoot->code, 1) === false && $contract->locateFile($aId, $docRoot->code, 1) === null, 'contract blocks non-stored version download');
$vNonStored->forceFill(['storage_status' => 'stored'])->save();

// Revoke folder permission -> blocks search, view, download, contract
hit('a', $f.'/folders/access', ['folder' => 1, 'revoke' => $bId], 302);
check(! str_contains(hit('b', $f.'?q=DocInRoot'), '<b>DocInRoot</b>'), 'revoking folder access removes doc from search');
hit('b', $f.'?folder=1', null, 404);
hit('b', $f.'?document=1', null, 404);
hit('b', $f.'/versions/1', null, 404);
check($contract->canViewVersion($bId, $docRoot->code) === false && $contract->describe($bId, $docRoot->code) === null, 'revoking folder access blocks contract');

// Archived doc blocked by contract
hit('a', $f.'/archive', ['document' => 1, 'archived' => 1], 302);
check($contract->canViewVersion($aId, $docRoot->code) === false && $contract->locateFile($aId, $docRoot->code) === null, 'contract blocks archived doc');
hit('a', $f.'/archive', ['document' => 1, 'archived' => 0], 302);
check($contract->canViewVersion($aId, $docRoot->code) === true, 'contract allows restored archived doc');

// Module disabled blocks contract
DB::table('system_modules')->where('code', 'Documents')->update(['enabled' => false]);
check($contract->canViewVersion($aId, $docRoot->code) === false && $contract->describe($aId, $docRoot->code) === null && $contract->locateFile($aId, $docRoot->code) === null, 'contract returns false/null when module disabled');
DB::table('system_modules')->where('code', 'Documents')->update(['enabled' => true]);

// ------------------------------------------------------------------
// 3. Move ACL expansion requires confirm_acl=1 + audit before/after
// ------------------------------------------------------------------
hit('a', $f.'/folders/access', ['folder' => 1, 'email' => 'b@example.test'], 302);
$permCountBefore = Permission::count();
// Moving DocPrivate (folder 5 -> folder 1 shared with B) expands ACL
hit('a', $f.'/move', ['document' => 6, 'target' => 1], 'invalid');
check(Document::findOrFail(6)->folder_id === 5, 'move document blocked without confirm_acl');
hit('a', $f.'/move', ['document' => 6, 'target' => 1, 'confirm_acl' => 1], 302);
check(Document::findOrFail(6)->folder_id === 1, 'move document allowed with confirm_acl=1');
check(Permission::count() === $permCountBefore, 'move does not mutate doc_permissions');
$moveAudit = DB::table('doc_audit_logs')->where(['entity_type' => 'document', 'entity_id' => 6, 'action' => 'move'])->latest('id')->first();
check($moveAudit && $moveAudit->before_state !== null && $moveAudit->after_state !== null, 'move records before_state and after_state audit');
check(str_contains($moveAudit->before_state, '"folder_id":5') && str_contains($moveAudit->after_state, '"folder_id":1'), 'move audit contains source and target folders');

// Moving a restricted doc into shared folder does NOT expand ACL -> succeeds without confirm_acl
hit('a', $f.'/folders', ['name' => 'PrivateTarget'], 302);
hit('a', $f.'/move', ['document' => 5, 'target' => 6], 302);
hit('a', $f.'/move', ['document' => 5, 'target' => 1], 302);

// Moving an inheriting folder under shared RootShared requires confirm_acl
hit('a', $f.'/folders', ['name' => 'MoveMe', 'parent' => 5], 302);
hit('a', $f.'/move', ['folder' => 7, 'target' => 1], 'invalid');
check(Folder::findOrFail(7)->parent_id === 5, 'move folder blocked without confirm_acl');
hit('a', $f.'/move', ['folder' => 7, 'target' => 1, 'confirm_acl' => 1], 302);
check(Folder::findOrFail(7)->parent_id === 1, 'move folder allowed with confirm_acl=1');

// ------------------------------------------------------------------
// 4. Trash, restore, purge-request, retention hold
// ------------------------------------------------------------------
$shareLink = ShareLink::forceCreate([
    'document_id' => 6,
    'version_id' => $docPrivate->current_version_id,
    'token_hash' => hash('sha256', Str::random(32)),
    'allowed_actions' => ['view'],
    'created_by' => $aId,
]);
hit('a', $f.'/access', ['document' => 6, 'email' => 'b@example.test'], 302);

// Non-owner cannot trash/restore/purge/retention
hit('b', $f.'/trash', ['document' => 6, 'reason' => 'unauthorized'], 404);
hit('b', $f.'/retention', ['document' => 6, 'retention_hold' => 1, 'reason' => 'unauthorized'], 404);

// Trash revokes share link + direct grant, disappears everywhere including contract
hit('a', $f.'/trash', ['document' => 6, 'reason' => 'no longer needed'], 302);
$docPrivate->refresh();
check($docPrivate->status->value === 'trashed', 'doc moved to trashed');
check(ShareLink::findOrFail($shareLink->id)->revoked_at !== null, 'trash revokes share links');
check($contract->canViewVersion($aId, $docPrivate->code) === false && $contract->describe($aId, $docPrivate->code) === null, 'trashed doc hidden from contract');
hit('a', $f.'?document=6', null, 404);
hit('a', $f.'/versions/'.$docPrivate->current_version_id, null, 404);
check(str_contains(hit('a', $f.'?scope=trash'), 'DocPrivate'), 'trashed doc appears in scope=trash for owner');
check(! str_contains(hit('b', $f.'?scope=trash'), 'DocPrivate'), 'trashed doc hidden from non-owner scope=trash');

// Restore trashed -> active (does not re-enable share link or direct grant)
hit('a', $f.'/restore', ['document' => 6, 'reason' => 'restore check'], 302);
check(Document::findOrFail(6)->status->value === 'active', 'restore moves trashed back to active');
check(ShareLink::findOrFail($shareLink->id)->revoked_at !== null, 'restore keeps revoked share link revoked');
check(Permission::where(['resource_type' => 'document', 'resource_id' => 6, 'subject_id' => (string) $bId])->whereNull('revoked_at')->doesntExist(), 'restore does not re-grant direct permission');

// Retention requires reason; blocks purge-request
hit('a', $f.'/retention', ['document' => 6, 'retention_hold' => 1], 'invalid');
hit('a', $f.'/retention', ['document' => 6, 'retention_hold' => 1, 'reason' => 'audit hold'], 302);
check(Document::findOrFail(6)->retention_hold === true, 'retention_hold enabled');
hit('a', $f.'/trash', ['document' => 6, 'reason' => 'ready to purge'], 302);
hit('a', $f.'/purge-request', ['document' => 6, 'reason' => 'try purge'], 409);
check(Document::findOrFail(6)->status->value === 'trashed', 'purge-request blocked by retention_hold');

// Disable retention -> purge-request moves to pending_purge WITHOUT deleting DB rows or files
hit('a', $f.'/retention', ['document' => 6, 'retention_hold' => 0, 'reason' => 'hold expired'], 302);
$v6 = DocumentVersion::findOrFail($docPrivate->current_version_id);
check(Storage::disk('local')->exists($v6->storage_path), 'source file exists before purge-request');
hit('a', $f.'/purge-request', ['document' => 6, 'reason' => 'approved'], 302);
check(Document::findOrFail(6)->status->value === 'pending_purge', 'purge-request sets pending_purge');
check(Storage::disk('local')->exists($v6->storage_path), 'purge-request does NOT delete physical file');
hit('a', $f.'/restore', ['document' => 6], 409);
check(DB::table('doc_audit_logs')->where(['entity_id' => 6, 'action' => 'retention_on', 'reason' => 'audit hold'])->exists(), 'retention audit records reason');
check(DB::table('doc_audit_logs')->where(['entity_id' => 6, 'action' => 'purge_request', 'reason' => 'approved'])->exists(), 'purge-request audit records reason');

// ------------------------------------------------------------------
// 5. Optimistic locking (row_version) & duplicate version 409
// ------------------------------------------------------------------
$docLock = Document::findOrFail(2);
$rv = (int) $docLock->row_version;
hit('a', $f.'/access', ['document' => 2, 'email' => 'b@example.test', 'row_version' => $rv - 1], 409);
hit('a', $f.'/access', ['document' => 2, 'email' => 'b@example.test', 'row_version' => $rv], 302);
check((int) Document::findOrFail(2)->row_version === $rv + 1, 'share increments doc row_version');

$rv = (int) Document::findOrFail(2)->row_version;
hit('a', $f.'/upload', ['document' => 2, 'request_id' => (string) Str::uuid(), 'note' => 'stale', 'row_version' => $rv - 1], 409, ['file' => fileData('stale')]);
hit('a', $f.'/upload', ['document' => 2, 'request_id' => (string) Str::uuid(), 'note' => 'v2', 'row_version' => $rv], 302, ['file' => fileData('v2')]);
$docLock->refresh();
check((int) $docLock->row_version === $rv + 1, 'upload new version increments doc row_version');

$rv = (int) $docLock->row_version;
hit('a', $f.'/current', ['document' => 2, 'version' => 2, 'row_version' => $rv - 1], 409);
hit('a', $f.'/move', ['document' => 2, 'target' => 2, 'row_version' => $rv - 1], 409);
hit('a', $f.'/archive', ['document' => 2, 'archived' => 1, 'row_version' => $rv - 1], 409);
hit('a', $f.'/trash', ['document' => 2, 'row_version' => $rv - 1], 409);

$fRv = (int) Folder::findOrFail(1)->row_version;
hit('a', $f.'/folders/access', ['folder' => 1, 'revoke' => $bId, 'row_version' => $fRv - 1], 409);
hit('a', $f.'/folders/access', ['folder' => 1, 'revoke' => $bId, 'row_version' => $fRv], 302);
check((int) Folder::findOrFail(1)->row_version === $fRv + 1, 'folderAccess increments folder row_version');

// Duplicate version conflict helper verified via controller reflection
$ctrl = app(\Modules\Documents\Http\Controllers\DocumentsController::class);
$m = new ReflectionMethod($ctrl, 'isUniqueVersionConflict');
$dupEx = new \Illuminate\Database\QueryException('doc_core', 'insert into doc_versions', [], new \PDOException('UNIQUE constraint failed: doc_versions.document_id, doc_versions.version_no', 23000));
$dupEx->errorInfo = ['23000', 19, 'UNIQUE constraint failed: doc_versions.document_id, doc_versions.version_no'];
check($m->invoke($ctrl, $dupEx) === true, 'isUniqueVersionConflict detects duplicate version_no');

// ------------------------------------------------------------------
// 6. RenderText processing, warning detection & ready immutability
// ------------------------------------------------------------------
function makeTextVersion(Document $doc, int $versionNo, string $content): DocumentVersion
{
    $hash = hash('sha256', $content);
    $path = 'documents/files/test-'.$versionNo.'-'.Str::random(6).'.txt';
    Storage::disk('local')->put($path, $content);

    return $doc->versions()->forceCreate([
        'version_no' => $versionNo,
        'storage_path' => $path,
        'original_filename' => "test-$versionNo.txt",
        'mime_type' => 'text/plain',
        'size_bytes' => strlen($content),
        'sha256' => $hash,
        'storage_status' => 'stored',
        'render_status' => 'pending',
        'client_req_id' => (string) Str::uuid(),
        'created_by' => $doc->owner_id,
    ]);
}

$vWs = makeTextVersion($docRoot, 10, "   \n\t  \r\n  ");
(new RenderText($vWs->id))->handle();
$vWs->refresh();
check($vWs->render_status->value === 'warning' && str_contains((string) $vWs->render_error, 'cần đối chiếu/OCR'), 'RenderText flags whitespace-only as warning');

$vFffd = makeTextVersion($docRoot, 11, "Hello \u{FFFD} world");
(new RenderText($vFffd->id))->handle();
$vFffd->refresh();
check($vFffd->render_status->value === 'warning' && str_contains((string) $vFffd->render_error, 'cần đối chiếu/OCR'), 'RenderText flags U+FFFD as warning');

$vCtrl = makeTextVersion($docRoot, 12, "Hello \x07 world");
(new RenderText($vCtrl->id))->handle();
$vCtrl->refresh();
check($vCtrl->render_status->value === 'warning' && str_contains((string) $vCtrl->render_error, 'cần đối chiếu/OCR'), 'RenderText flags control char as warning');

$vBadUtf8 = makeTextVersion($docRoot, 13, "\xFF\xFEinvalid");
(new RenderText($vBadUtf8->id))->handle();
$vBadUtf8->refresh();
check($vBadUtf8->render_status->value === 'failed', 'RenderText fails invalid UTF-8');

$vReady = makeTextVersion($docRoot, 14, "Clean text line 1\nLine 2");
(new RenderText($vReady->id))->handle();
$vReady->refresh();
check($vReady->render_status->value === 'ready' && $vReady->markdown_path !== null, 'RenderText marks clean text ready');
// Tamper source file; re-running RenderText must NOT overwrite ready version
Storage::disk('local')->put($vReady->storage_path, 'corrupted');
(new RenderText($vReady->id))->handle();
$vReady->refresh();
check($vReady->render_status->value === 'ready' && $vReady->render_error === null, 'RenderText does not overwrite ready version');

// Verify failed() transitions processing -> failed
$vProc = makeTextVersion($docRoot, 15, 'checksum ok');
$vProc->forceFill(['render_status' => 'processing'])->save();
(new RenderText($vProc->id))->failed(new RuntimeException('boom'));
$vProc->refresh();
check($vProc->render_status->value === 'failed', 'RenderText failed() updates processing status to failed');

echo "PASS $n\n";
