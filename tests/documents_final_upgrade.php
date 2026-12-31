<?php

// php tests/documents_final_upgrade.php <ERP root>
// Verifies Stage 1-4 Documents upgrades on SQLite in-memory:
// rate limiting (429 + Retry-After), AI status JSON endpoint, storage quota,
// freeform tags + advanced filters, password-protected share links + access_count,
// bulk actions ACL, AI override audit, PDF FlateDecode extraction, and rollback.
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
use Modules\Documents\Jobs\RenderText;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\Folder;
use Modules\Documents\Models\ShareLink;
use Modules\Documents\Models\Tag;
use Modules\Documents\Services\StorageQuotaService;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

$root = realpath($argv[1] ?? __DIR__.'/../../PrivateCore/Runtime');
if (! $root || ! is_file($root.'/vendor/autoload.php')) {
    throw new LogicException('Thiếu ERP.Core');
}
chdir($root);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$connName = 'dd_doc_fu_'.Str::random(6);
$_ENV['CACHE_STORE'] = $_SERVER['CACHE_STORE'] = 'array';
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://127.0.0.1:8080/'));
$kernel->bootstrap();
config([
    'database.default' => $connName,
    "database.connections.{$connName}" => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
    'queue.default' => 'sync',
    'cache.default' => 'array',
    'session.driver' => 'array',
    'hashing.bcrypt.rounds' => 4,
    'documents.documents.user_quota_bytes' => 50000,
    'documents.documents.quota_warn_percent' => 80,
]);
$dir = storage_path('framework/testing/dd-fu-'.Str::random(10));
config(['filesystems.disks.local.root' => $dir]);
Storage::forgetDisk('local');
register_shutdown_function(function () use ($dir): void {
    if (is_dir($dir)) {
        (new Filesystem)->deleteDirectory($dir);
    }
});

Artisan::call('migrate', ['--force' => true]);
$role = Role::firstOrCreate(['name' => 'documents.fu', 'guard_name' => 'web']);
$perm = SpatiePermission::firstOrCreate(['name' => 'access Documents', 'guard_name' => 'web']);
$role->givePermissionTo($perm);
app(PermissionRegistrar::class)->forgetCachedPermissions();

$owner = User::create(['name' => 'FU Owner', 'email' => 'fu.owner@test.local', 'password' => bcrypt('secret12345')]);
$other = User::create(['name' => 'FU Other', 'email' => 'fu.other@test.local', 'password' => bcrypt('secret12345')]);
$owner->assignRole($role);
$other->assignRole($role);
$users = ['o' => $owner, 'x' => $other];
$checks = 0;

function fuCheck(bool $ok, string $msg): void
{
    global $checks;
    if (! $ok) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    $checks++;
    echo "{$checks} OK {$msg}\n";
}

function fuHit(string $who, string $method, string $url, array $data = [], ?int $expect = 200, array $files = [], array $headers = []): \Symfony\Component\HttpFoundation\Response
{
    global $kernel, $users;
    Auth::forgetGuards();
    Auth::setUser($users[$who]);
    $srv = array_merge(['HTTP_ACCEPT' => 'text/html'], $headers);
    $req = Request::create('http://127.0.0.1:8080'.$url, $method, $data, [], $files, $srv);
    $res = $kernel->handle($req);
    $kernel->terminate($req, $res);
    if ($expect !== null) {
        fuCheck($res->getStatusCode() === $expect, "{$who} {$method} {$url} -> {$res->getStatusCode()} (expect {$expect})");
    }

    return $res;
}

function fuTmp(string $content, string $name, string $mime = 'text/plain'): UploadedFile
{
    $p = tempnam(sys_get_temp_dir(), 'fu_');
    file_put_contents($p, $content);

    return new UploadedFile($p, $name, $mime, null, true);
}

$f = '/modules/documents';
fuHit('o', 'POST', "$f/folders", ['name' => 'FU Root', 'visibility' => 'restricted'], 302);
fuHit('o', 'POST', "$f/folders", ['name' => 'FU Second', 'visibility' => 'restricted'], 302);
fuHit('x', 'POST', "$f/folders", ['name' => 'Other Root', 'visibility' => 'restricted'], 302);
$folderO = Folder::where('owner_id', $owner->id)->where('name', 'FU Root')->firstOrFail();
$folderO2 = Folder::where('owner_id', $owner->id)->where('name', 'FU Second')->firstOrFail();
$folderX = Folder::where('owner_id', $other->id)->firstOrFail();

// 1. Upload & AI status JSON polling endpoint
fuHit('o', 'POST', "$f/upload", [
    'folder' => $folderO->id,
    'title' => 'Hop dong alpha',
    'request_id' => (string) Str::uuid(),
], 302, ['file' => fuTmp('Noi dung hop dong dich vu ERP dac biet', 'alpha.txt')]);
fuHit('x', 'POST', "$f/upload", [
    'folder' => $folderX->id,
    'title' => 'Other doc',
    'request_id' => (string) Str::uuid(),
], 302, ['file' => fuTmp('Tai lieu rieng cua other', 'other.txt')]);

$docO = Document::where('owner_id', $owner->id)->firstOrFail();
$docX = Document::where('owner_id', $other->id)->firstOrFail();

$statusRes = fuHit('o', 'GET', "$f/ai/{$docO->id}/status", [], 200, [], ['HTTP_ACCEPT' => 'application/json']);
$statusJson = json_decode((string) $statusRes->getContent(), true);
fuCheck(is_array($statusJson) && array_key_exists('running', $statusJson), 'AI status JSON returns running flag');
fuHit('x', 'GET', "$f/ai/{$docO->id}/status", [], 404, [], ['HTTP_ACCEPT' => 'application/json']);

// 2. Storage Quota warning + hard limit rejection on upload & copy
$quotaSvc = app(StorageQuotaService::class);
$qBefore = $quotaSvc->summaryForUser($owner->id);
fuCheck($qBefore['quota_bytes'] === 50000 && $qBefore['used_bytes'] > 0, 'quota summary tracks live usage');

$bigContent = str_repeat('Q', 45000);
fuHit('o', 'POST', "$f/upload", [
    'folder' => $folderO->id,
    'title' => 'Quota Heavy',
    'request_id' => (string) Str::uuid(),
], 302, ['file' => fuTmp($bigContent, 'heavy.txt')]);
$docHeavy = Document::where('title', 'Quota Heavy')->firstOrFail();
$qWarn = $quotaSvc->summaryForUser($owner->id);
fuCheck($qWarn['warning'] === true && $qWarn['percent'] >= 80, 'quota triggers warning >=80%');

$resOver = fuHit('o', 'POST', "$f/upload", [
    'folder' => $folderO->id,
    'title' => 'Quota Overflow',
    'request_id' => (string) Str::uuid(),
], 302, ['file' => fuTmp(str_repeat('X', 15000), 'overflow.txt')]);
fuCheck(Document::where('title', 'Quota Overflow')->count() === 0, 'quota blocks upload exceeding limit');

// Copy also enforces quota
$resCopyOver = fuHit('o', 'POST', "$f/copy", ['document' => $docHeavy->id, 'folder' => $folderO->id], 302);
fuCheck(Document::where('owner_id', $owner->id)->count() === 2, 'quota blocks copy exceeding limit');

// Purge releases quota
fuHit('o', 'POST', "$f/trash", ['document' => $docHeavy->id, 'reason' => 'Test purge quota'], 302);
fuHit('o', 'POST', "$f/purge", ['document' => $docHeavy->id, 'reason' => 'Confirm purge quota'], 302);
$qAfter = $quotaSvc->summaryForUser($owner->id);
fuCheck($qAfter['used_bytes'] < $qWarn['used_bytes'], 'purge releases reserved quota bytes');

// 3. Freeform Tags & Advanced Filters
fuHit('o', 'POST', "$f/tags", ['document' => $docO->id, 'tags' => 'ke-toan, quy-4, hop-dong'], 302);
fuCheck($docO->fresh()->tags()->count() === 3, 'attached 3 freeform tags');
$tagHtml = fuHit('o', 'GET', "$f?tag=ke-toan");
fuCheck(str_contains($tagHtml->getContent(), 'Hop dong alpha'), 'filter by tag returns matching doc');
$extHtml = fuHit('o', 'GET', "$f?ext=txt&sort=title_asc&in_content=1&q=dac%20biet");
fuCheck(str_contains($extHtml->getContent(), 'Hop dong alpha'), 'advanced filter ext+sort+in_content matches');
$creatorHtml = fuHit('o', 'GET', "$f?creator=fu.owner");
fuCheck(str_contains($creatorHtml->getContent(), 'Hop dong alpha'), 'filter by creator matches');
$noMatchHtml = fuHit('o', 'GET', "$f?date_from=2099-01-01");
fuCheck(! str_contains($noMatchHtml->getContent(), 'Hop dong alpha'), 'date_from filter excludes older doc');

$tagToDetach = Tag::where('owner_id', $owner->id)->where('slug', 'quy-4')->firstOrFail();
fuHit('o', 'POST', "$f/tags/detach", ['document' => $docO->id, 'tag_id' => $tagToDetach->id], 302);
fuCheck($docO->fresh()->tags()->count() === 2, 'detached tag cleanly');

// 4. Password-protected Share Links + access_count
fuHit('o', 'POST', "$f/share-links", [
    'document' => $docO->id,
    'allowed_actions' => ['view', 'download'],
    'password' => 'Pass@2026',
], 302);
$shareUrl = (string) session('new_share_link');
if ($shareUrl === '') {
    $shareUrl = (string) session('share_link_url');
}
$token = '';
if (preg_match('/\/s\/([a-f0-9]{64})/', $shareUrl, $m)) {
    $token = $m[1];
}
fuCheck(strlen($token) === 64, 'created password-protected share link token');
$sl = ShareLink::latest('id')->firstOrFail();
fuCheck(! empty($sl->password_hash), 'share link stores hashed password only');

// Locked prompt shown before unlock
$lockedRes = fuHit('x', 'GET', "$f/s/{$token}", [], 200);
fuCheck(str_contains((string) $lockedRes->getContent(), 'Mở khóa tài liệu'), 'password prompt blocks preview');
fuCheck(! str_contains((string) $lockedRes->getContent(), 'dac biet'), 'locked response leaks no document content');

// Wrong password rejected & audited
fuHit('x', 'POST', "$f/s/{$token}/unlock", ['password' => 'WrongPass'], 302);
fuCheck(DB::table('doc_audit_logs')->where('action', 'share_link_unlock_failed')->exists(), 'wrong share password audited');

// Correct password unlocks and increments access_count
fuHit('x', 'POST', "$f/s/{$token}/unlock", ['password' => 'Pass@2026'], 302);
$unlockedRes = fuHit('x', 'GET', "$f/s/{$token}", [], 200);
fuCheck(str_contains((string) $unlockedRes->getContent(), 'dac biet'), 'correct password unlocks preview');
fuCheck((int) $sl->fresh()->access_count >= 1, 'access_count incremented on unlocked view');

// 5. Bulk actions + strict per-doc ACL (outsider doc skipped)
fuHit('o', 'POST', "$f/bulk", [
    'action' => 'favorite',
    'document_ids' => [$docO->id, $docX->id],
], 302);
fuCheck(DB::table('doc_favorites')->where('user_id', $owner->id)->where('document_id', $docO->id)->exists(), 'bulk favorite applies to owned doc');
fuCheck(! DB::table('doc_favorites')->where('user_id', $owner->id)->where('document_id', $docX->id)->exists(), 'bulk favorite skips outsider doc');

fuHit('o', 'POST', "$f/bulk", [
    'action' => 'move',
    'document_ids' => [$docO->id, $docX->id],
    'target_folder' => $folderO2->id,
], 302);
fuCheck((int) $docO->fresh()->folder_id === (int) $folderO2->id, 'bulk move moves owned doc');
fuCheck((int) $docX->fresh()->folder_id === (int) $folderX->id, 'bulk move skips outsider doc');

fuHit('o', 'POST', "$f/bulk", [
    'action' => 'trash',
    'document_ids' => [$docO->id, $docX->id],
    'reason' => 'Bulk trash test',
], 302);
fuCheck($docO->fresh()->status->value === 'trashed' && $docX->fresh()->status->value === 'active', 'bulk trash respects ACL');

fuHit('o', 'POST', "$f/bulk", [
    'action' => 'restore',
    'document_ids' => [$docO->id],
], 302);
fuCheck($docO->fresh()->status->value === 'active', 'bulk restore restores trashed doc');

// 6. PDF /FlateDecode safe extraction & needs_ocr fallback
$compressed = gzcompress('BT (Bao cao tai chinh tong hop quy 4 nam 2026 ERP) Tj ET');
$pdfBytes = "%PDF-1.4\n1 0 obj<< /Filter /FlateDecode >>stream\n{$compressed}\nendstream\nendobj\n%%EOF";
fuHit('o', 'POST', "$f/upload", [
    'folder' => $folderO->id,
    'title' => 'PDF FlateDecode',
    'request_id' => (string) Str::uuid(),
], 302, ['file' => fuTmp($pdfBytes, 'report.pdf', 'application/pdf')]);
$docPdf = Document::where('title', 'PDF FlateDecode')->firstOrFail();
RenderText::dispatchSync($docPdf->current_version_id);
$pdfVer = $docPdf->currentVersion->fresh();
$pdfPreview = $pdfVer->markdown_path ? (string) Storage::disk('local')->get($pdfVer->markdown_path) : '';
fuCheck($pdfVer->parser_version === 'pdf-flate-v2' && str_contains($pdfPreview, 'Bao cao tai chinh tong hop quy 4 nam 2026 ERP'), 'PDF FlateDecode text extracted cleanly');

// Scanned/empty PDF triggers needs_ocr warning
$emptyPdf = "%PDF-1.4\n1 0 obj<< /Type /Catalog >>endobj\n%%EOF";
fuHit('o', 'POST', "$f/upload", [
    'folder' => $folderO->id,
    'title' => 'PDF Empty',
    'request_id' => (string) Str::uuid(),
], 302, ['file' => fuTmp($emptyPdf, 'scan.pdf', 'application/pdf')]);
$docScan = Document::where('title', 'PDF Empty')->firstOrFail();
RenderText::dispatchSync($docScan->current_version_id);
$scanFlags = $docScan->currentVersion->fresh()->warning_flags_json ?? [];
fuCheck(in_array('needs_ocr', $scanFlags, true), 'empty PDF flags needs_ocr');

// 7. Rate limiting returns HTTP 429 + Retry-After
config(['documents.documents.rate_limits.mutate_per_minute' => 2]);
\Illuminate\Support\Facades\RateLimiter::clear(md5('documents-mutate:'.$owner->id));
$hit429 = false;
$hasRetry = false;
for ($i = 0; $i < 6; $i++) {
    $r = fuHit('o', 'POST', "$f/tags", ['document' => $docO->id, 'tags' => 'rl-test'], null);
    if ($r->getStatusCode() === 429) {
        $hit429 = true;
        $hasRetry = $r->headers->has('Retry-After');
        break;
    }
}
fuCheck($hit429 && $hasRetry, 'rate limiter returns HTTP 429 with Retry-After');

// 8. Migration up -> down -> up rollback
$m = require $root.'/Modules/Documents/Database/Migrations/2026_12_31_000003_documents_tags_quota_and_share_password.php';
$m->down();
fuCheck(! \Illuminate\Support\Facades\Schema::hasTable('doc_tags'), 'migration down drops doc_tags');
$m->up();
fuCheck(\Illuminate\Support\Facades\Schema::hasTable('doc_tags'), 'migration up restores doc_tags');

echo "PASS {$checks}\n";
