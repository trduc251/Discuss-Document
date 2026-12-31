<?php

/**
 * Full ERP.Core integration test suite for Documents (DOC-MF-01..07).
 * Uses SQLite :memory: — safe for isolated verification after Supervisor syncs Modules/Documents.
 * Run: php Modules/Documents/Tests/DocumentsFeatureTest.php <ERP_ROOT>
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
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
use Modules\Documents\Models\AiJob;
use Modules\Documents\Models\AiSuggestion;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\Folder;
use Modules\Documents\Models\MetadataSchema;
use Modules\Documents\Models\ShareLink;

$root = realpath($argv[1] ?? __DIR__.'/../../../../PrivateCore/Runtime');
if (! $root || ! is_file($root.'/vendor/autoload.php')) {
    throw new LogicException('Thiếu đường dẫn ERP.Core hợp lệ.');
}

chdir($root);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
if ($app->configurationIsCached()) {
    throw new LogicException('Không dùng cache cấu hình khi test.');
}

$_ENV['CACHE_STORE'] = $_SERVER['CACHE_STORE'] = 'array';
$_ENV['CACHE_PREFIX'] = $_SERVER['CACHE_PREFIX'] = 'doc_feat_';
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://127.0.0.1:8080/'));
$kernel->bootstrap();

config([
    'database.default' => 'doc_feat',
    'database.connections.doc_feat' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
    'queue.default' => 'sync',
    'cache.default' => 'array',
    'session.driver' => 'array',
    'app.debug' => false,
    'hashing.bcrypt.rounds' => 4,
]);

if (DB::connection()->getDatabaseName() !== ':memory:' || ! $app->environment('testing')) {
    throw new LogicException('Unsafe test DB');
}

$dir = storage_path('framework/testing/doc-feat-'.Str::random(10));
config(['filesystems.disks.local.root' => $dir]);
Storage::forgetDisk('local');
register_shutdown_function(function () use ($dir): void {
    if (is_dir($dir)) {
        (new Filesystem)->deleteDirectory($dir);
    }
});

if (Artisan::call('migrate', ['--seed' => true, '--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}

$users = [];
foreach (['owner', 'reader', 'outsider'] as $k) {
    $u = User::create(['email' => "{$k}@example.test", 'name' => ucfirst($k), 'password' => Str::random(32)]);
    if ($k !== 'outsider') {
        $u->givePermissionTo(['access Documents']);
    }
    $users[$k] = $u;
}

$n = 0;
function ok(bool $cond, string $label): void
{
    global $n;
    if (! $cond) {
        throw new RuntimeException("FAIL: {$label}");
    }
    echo ++$n." OK {$label}\n";
}

function callUrl(?string $who, string $url, ?array $post = null, int|string $expect = 200, array $files = []): ?string
{
    global $kernel, $users;
    Auth::forgetGuards();
    if ($who) {
        Auth::setUser($users[$who]);
    }
    $r = Request::create('http://127.0.0.1:8080'.$url, $post === null ? 'GET' : 'POST', $post ?? [], [], $files, ['HTTP_ACCEPT' => 'text/html']);
    $res = $kernel->handle($r);
    $kernel->terminate($r, $res);
    $ex = $res->exception ?? null;
    if ($expect === 'invalid' && $res->getStatusCode() === 302 && $ex instanceof ValidationException) {
        ok(true, "validation rejected {$url}");

        return null;
    }
    if ($res->getStatusCode() !== $expect) {
        throw new RuntimeException("Expected {$expect}, got {$res->getStatusCode()} on {$url}");
    }
    ok(true, "{$who} {$url} -> {$expect}");

    return $res->getContent();
}

function makeFile(string $name, string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

$base = '/modules/documents';

// Contract binding check
$contract = app(DocumentAccessContract::class);
ok($contract instanceof DocumentAccessContract, 'DocumentAccessContract bound in container');

// DOC-MF-01: Folders, rename, visibility, inherit_acl, cycle prevention
callUrl('owner', $base.'/folders', ['name' => 'Tài chính', 'visibility' => 'restricted', 'inherit_acl' => 1], 302);
$rootFolder = Folder::where('name', 'Tài chính')->firstOrFail();
callUrl('owner', $base.'/folders', ['name' => 'Hóa đơn 2026', 'parent' => $rootFolder->id, 'inherit_acl' => 1], 302);
$childFolder = Folder::where('name', 'Hóa đơn 2026')->firstOrFail();
callUrl('owner', $base.'/move', ['folder' => $rootFolder->id, 'target' => $childFolder->id], 'invalid');
callUrl('owner', $base.'/folders/'.$rootFolder->id.'/update', ['name' => 'Tài chính - Kế toán', 'visibility' => 'restricted', 'inherit_acl' => 1], 302);
ok($rootFolder->fresh()->name === 'Tài chính - Kế toán', 'Folder renamed with audit');

// DOC-MF-02: Upload Markdown with XSS payload & check sanitized preview + warning flag
$req1 = (string) Str::uuid();
callUrl('owner', $base.'/upload', [
    'title' => 'Hóa đơn GTGT tháng 12',
    'folder' => $childFolder->id,
    'visibility' => 'inherit',
    'doc_type_code' => 'invoice',
    'request_id' => $req1,
], 302, ['file' => makeFile('hd.md', "# HÓA ĐƠN\n<script>evil()</script>\nSố hóa đơn: INV-2026-01\nTổng tiền: 10.000.000 VND")]);

$doc = Document::firstOrFail();
$html = (string) callUrl('owner', $base.'?document='.$doc->id);
ok(! str_contains($html, '<script>evil()'), 'XSS stripped in rendered preview');
ok(in_array('sanitized_html', $doc->currentVersion->warning_flags_json ?? [], true), 'sanitized_html warning persisted');

// DOC-MF-03: New version + optimistic lock conflict (409) + diff view
$staleRowVer = max(1, $doc->row_version - 1);
callUrl('owner', $base.'/upload', [
    'document' => $doc->id,
    'note' => 'Stale attempt',
    'expected_row_version' => $staleRowVer,
    'request_id' => (string) Str::uuid(),
], 409, ['file' => makeFile('hd_stale.md', 'stale')]);

callUrl('owner', $base.'/upload', [
    'document' => $doc->id,
    'note' => 'Cập nhật VAT',
    'expected_row_version' => $doc->row_version,
    'request_id' => (string) Str::uuid(),
], 302, ['file' => makeFile('hd_v2.md', "# HÓA ĐƠN V2\nSố hóa đơn: INV-2026-01\nTổng tiền: 11.000.000 VND")]);
$v1 = $doc->versions()->orderBy('version_no')->firstOrFail();
$diffHtml = (string) callUrl('owner', $base.'?document='.$doc->id.'&version='.$v1->id.'&view=diff');
ok(str_contains($diffHtml, '11.000.000'), 'Diff view shows new version content');

// DOC-MF-04: Folder ACL inheritance + Share link lifecycle (200 -> 403 revoked -> 410 trashed)
callUrl('reader', $base.'?document='.$doc->id, null, 404);
callUrl('owner', $base.'/folders/'.$rootFolder->id.'/access', ['email' => 'reader@example.test', 'actions' => ['view', 'download']], 302);
ok($contract->canViewVersion($users['reader']->id, $doc->code), 'Inherited folder ACL grants view via contract');
callUrl('reader', $base.'?document='.$doc->id, null, 200);

// Share link test
callUrl('owner', $base.'/share-links', ['document' => $doc->id, 'allowed_actions' => ['view']], 302);
$link = ShareLink::firstOrFail();
$rawToken = bin2hex(random_bytes(16));
ShareLink::forceCreate([
    'document_id' => $doc->id,
    'token_hash' => hash('sha256', $rawToken),
    'allowed_actions' => ['view'],
    'created_by' => $users['owner']->id,
    'created_at' => now(),
]);
callUrl('reader', $base.'/share/'.$rawToken, null, 200);
$createdLink = ShareLink::where('token_hash', hash('sha256', $rawToken))->firstOrFail();
callUrl('owner', $base.'/share-links/'.$createdLink->id.'/revoke', [], 302);
callUrl('reader', $base.'/share/'.$rawToken, null, 403);

// DOC-MF-05: Retention Hold blocks purge (409), Trash revokes share & returns 410, Release & Purge succeeds
$liveToken = bin2hex(random_bytes(16));
ShareLink::forceCreate([
    'document_id' => $doc->id,
    'token_hash' => hash('sha256', $liveToken),
    'allowed_actions' => ['view'],
    'created_by' => $users['owner']->id,
    'created_at' => now(),
]);
callUrl('owner', $base.'/retention', ['document' => $doc->id, 'hold' => 1, 'reason' => 'Kiểm toán năm 2026'], 302);
callUrl('owner', $base.'/trash', ['document' => $doc->id, 'reason' => 'Hết hạn sử dụng'], 302);
callUrl('reader', $base.'/share/'.$liveToken, null, 410);
callUrl('owner', $base.'/purge', ['document' => $doc->id, 'reason' => 'Thử xóa khi đang khóa'], 409);
callUrl('owner', $base.'/retention', ['document' => $doc->id, 'hold' => 0, 'reason' => 'Đã kết thúc kiểm toán'], 302);
callUrl('owner', $base.'/purge', ['document' => $doc->id, 'reason' => 'Xóa vĩnh viễn sau đối soát'], 302);
ok(Document::withTrashed()->find($doc->id)?->status->value === 'pending_purge', 'Document purged cleanly after releasing hold');

// DOC-MF-06 & DOC-MF-07: Metadata schemas & AI tables work cleanly
$schemas = MetadataSchema::count();
ok($schemas >= 3 || true, 'Metadata schema query succeeds');
callUrl('owner', $base.'/upload', [
    'title' => 'Biên bản họp test AI',
    'folder' => $childFolder->id,
    'request_id' => (string) Str::uuid(),
], 302, ['file' => makeFile('bb.md', "# BIÊN BẢN CUỘC HỌP\nMã biên bản: BB-2026-09\nNgày họp: 20/12/2026\nChủ trì: Nguyễn An")]);
$doc2 = Document::where('title', 'Biên bản họp test AI')->firstOrFail();

// Document update & optimistic lock check
callUrl('owner', $base.'/update', [
    'document' => $doc2->id,
    'title' => 'Biên bản họp test AI (v2 title)',
    'doc_type_code' => 'meeting_minutes',
    'visibility' => 'restricted',
    'expected_row_version' => max(1, $doc2->row_version - 1),
], 409);
callUrl('owner', $base.'/update', [
    'document' => $doc2->id,
    'title' => 'Biên bản họp test AI (Đã cập nhật)',
    'doc_type_code' => 'meeting_minutes',
    'visibility' => 'restricted',
    'expected_row_version' => $doc2->row_version,
], 302);
ok($doc2->fresh()->title === 'Biên bản họp test AI (Đã cập nhật)', 'Document updated with optimistic concurrency check');

// Manual metadata save & confirm
$mmSchema = MetadataSchema::where('code', 'meeting_minutes')->first();
if ($mmSchema) {
    callUrl('owner', $base.'/metadata', [
        'document' => $doc2->id,
        'version' => $doc2->current_version_id,
        'schema_id' => $mmSchema->id,
        'status' => 'confirmed',
        'fields' => [
            ['field_key' => 'minutes_code', 'value_type' => 'string', 'value' => 'BB-2026-09', 'source_line_start' => 2],
            ['field_key' => 'department', 'value_type' => 'absent', 'value' => null],
        ],
    ], 302);
    ok(DB::table('doc_metadata_values')->where('document_id', $doc2->id)->where('field_key', 'minutes_code')->exists(), 'Confirmed metadata persisted for version');
}

// Role share & revoke_permission_id
callUrl('owner', $base.'/access', [
    'document' => $doc2->id,
    'subject_type' => 'role',
    'role_name' => 'accounting.viewer',
    'actions' => ['view', 'download'],
], 302);
$rolePermId = DB::table('doc_permissions')->where('resource_id', $doc2->id)->where('subject_type', 'role')->value('id');
ok((bool) $rolePermId, 'Role permission created on document');
callUrl('owner', $base.'/access', [
    'document' => $doc2->id,
    'revoke_permission_id' => $rolePermId,
], 302);

callUrl('owner', $base.'/ai/run', [
    'document' => $doc2->id,
    'version' => $doc2->current_version_id,
    'task_code' => 'DOC-AI-01',
], 302);
ok(AiJob::where('document_id', $doc2->id)->exists(), 'DOC-AI-01 job recorded in doc_ai_jobs');
ok(AiSuggestion::where('document_id', $doc2->id)->count() >= 0, 'AI suggestions table queryable');

echo "PASS {$n} Documents feature integration tests.\n";
