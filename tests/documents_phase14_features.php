<?php

// php tests/documents_phase14_features.php <ERP root>
// Verifies Phase 14 features: multi-file upload, copy document ACL isolation,
// favorites/starred/recent scopes, grid/list layout, owner/editor/viewer presets,
// and strict zero-<script>/zero-<svg> + {!! !!} allowlist invariants.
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
use Modules\Documents\Models\Document;
use Modules\Documents\Models\Folder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

$root = realpath($argv[1] ?? __DIR__.'/../../PrivateCore/Runtime');
if (! $root || ! is_file($root.'/vendor/autoload.php')) {
    throw new LogicException('Thiếu ERP.Core');
}
chdir($root);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$connName = 'dd_doc_p14_'.Str::random(6);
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
]);
$dir = storage_path('framework/testing/dd-p14-'.Str::random(10));
config(['filesystems.disks.local.root' => $dir]);
Storage::forgetDisk('local');

Artisan::call('migrate', ['--force' => true]);
$role = Role::firstOrCreate(['name' => 'documents.tester', 'guard_name' => 'web']);
$perm = \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'access Documents', 'guard_name' => 'web']);
$role->givePermissionTo($perm);
app(PermissionRegistrar::class)->forgetCachedPermissions();

$owner = User::create(['name' => 'Doc Owner', 'email' => 'p14.owner@test.local', 'password' => bcrypt('secret12345')]);
$viewer = User::create(['name' => 'Doc Viewer', 'email' => 'p14.viewer@test.local', 'password' => bcrypt('secret12345')]);
$editor = User::create(['name' => 'Doc Editor', 'email' => 'p14.editor@test.local', 'password' => bcrypt('secret12345')]);
foreach ([$owner, $viewer, $editor] as $u) {
    $u->assignRole($role);
}
$users = ['o' => $owner, 'v' => $viewer, 'e' => $editor];
$checks = 0;

function p14check(bool $cond, string $msg): void
{
    global $checks;
    if (! $cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    $checks++;
    echo "{$checks} OK {$msg}\n";
}

function p14hit(string $who, string $method, string $url, array $data = [], int $expect = 200, array $files = []): string
{
    global $kernel, $users;
    Auth::forgetGuards();
    Auth::setUser($users[$who]);
    $req = Request::create('http://127.0.0.1:8080'.$url, $method, $data, [], $files, ['HTTP_ACCEPT' => 'text/html']);
    $res = $kernel->handle($req);
    $kernel->terminate($req, $res);
    p14check($res->getStatusCode() === $expect, "{$who} {$method} {$url} -> {$res->getStatusCode()} (expect {$expect})");

    return (string) $res->getContent();
}

function p14TmpFile(string $content, string $name): UploadedFile
{
    $p = tempnam(sys_get_temp_dir(), 'p14_');
    file_put_contents($p, $content);

    return new UploadedFile($p, $name, 'text/plain', null, true);
}

$f = '/modules/documents';
p14hit('o', 'POST', "$f/folders", ['name' => 'Phase14 Folder', 'visibility' => 'restricted'], 302);
$folderO = Folder::where('owner_id', $owner->id)->firstOrFail();
p14hit('v', 'POST', "$f/folders", ['name' => 'Viewer Own Folder', 'visibility' => 'restricted'], 302);
$folderV = Folder::where('owner_id', $viewer->id)->firstOrFail();

// 1. Multi-file upload via files[]
p14hit('o', 'POST', "$f/upload", [
    'folder' => $folderO->id,
    'request_id' => (string) Str::uuid(),
], 302, [
    'files' => [
        p14TmpFile('Noi dung tai lieu 1', 'batch-one.txt'),
        p14TmpFile("# Tieu de Markdown\n\nNoi dung batch 2", 'batch-two.md'),
    ],
]);
$docs = Document::where('owner_id', $owner->id)->orderBy('id')->get();
p14check($docs->count() === 2, 'multi-file upload created 2 documents');
$doc1 = $docs[0];
$doc2 = $docs[1];

// 2. Layout grid & list + zero <script> / zero <svg> check
$listHtml = p14hit('o', 'GET', "$f?layout=list");
$gridHtml = p14hit('o', 'GET', "$f?layout=grid");
p14check(str_contains($gridHtml, 'doc-grid') && str_contains($listHtml, 'doc-list'), 'grid and list layouts render properly');
p14check(! str_contains(strtolower($gridHtml), '<script') && ! str_contains(strtolower($gridHtml), '<svg'), 'grid view has zero <script> and zero <svg>');
p14check(str_contains($gridHtml, 'doc-dropzone') && str_contains($gridHtml, 'multiple'), 'native HTML5 multi-file dropzone rendered');

// 3. Favorites & Recent scopes
p14hit('o', 'POST', "$f/favorite", ['document' => $doc1->id], 302);
$starHtml = p14hit('o', 'GET', "$f?scope=starred");
p14check(str_contains($starHtml, $doc1->title) && ! str_contains($starHtml, $doc2->title), 'scope=starred shows only favorited document');
$recentHtml = p14hit('o', 'GET', "$f?scope=recent");
p14check(str_contains($recentHtml, $doc1->title) && str_contains($recentHtml, $doc2->title), 'scope=recent shows recent documents');
p14hit('o', 'POST', "$f/favorite", ['document' => $doc1->id], 302);
p14check(DB::table('doc_favorites')->where('user_id', $owner->id)->count() === 0, 'toggle removes favorite');

// 4. Viewer preset (view + download, NO upload)
p14hit('o', 'POST', "$f/access", [
    'document' => $doc1->id,
    'email' => $viewer->email,
    'preset' => 'viewer',
], 302);
$viewerHtml = p14hit('v', 'GET', "$f?document={$doc1->id}");
p14check(str_contains($viewerHtml, $doc1->title), 'viewer can read shared document');
p14hit('v', 'GET', "$f/versions/{$doc1->current_version_id}", [], 200);
p14hit('v', 'POST', "$f/upload", [
    'document' => $doc1->id,
    'note' => 'viewer should not upload',
    'request_id' => (string) Str::uuid(),
], 404, ['file' => p14TmpFile('nope', 'nope.txt')]);

// 5. Copy document creates independent private copy (NO inherited grants)
p14hit('v', 'POST', "$f/copy", ['document' => $doc1->id, 'folder' => $folderV->id, 'title' => 'Ban sao rieng'], 302);
$copy = Document::where('owner_id', $viewer->id)->where('title', 'Ban sao rieng')->firstOrFail();
p14check($copy->code !== $doc1->code && $copy->currentVersion->storage_path !== $doc1->currentVersion->storage_path, 'copy has independent code & storage blob');
p14check(Storage::disk('local')->exists($copy->currentVersion->storage_path), 'copied file exists on disk');
p14check(DB::table('doc_permissions')->where('resource_type', 'document')->where('resource_id', $copy->id)->count() === 0, 'copy does not inherit old ACL grants');

// 6. Editor preset (view + download + upload + manage)
p14hit('o', 'POST', "$f/access", [
    'document' => $doc2->id,
    'email' => $editor->email,
    'preset' => 'editor',
], 302);
p14hit('e', 'POST', "$f/upload", [
    'document' => $doc2->id,
    'note' => 'editor v2 update',
    'request_id' => (string) Str::uuid(),
], 302, ['file' => p14TmpFile('v2 content by editor', 'batch-two-v2.md')]);
$doc2->refresh();
p14check($doc2->versions()->count() === 2, 'editor can upload new version');

// 7. Blade {!! !!} invariant check
$wsBlade = file_get_contents($root.'/Modules/Documents/Resources/views/workspace.blade.php');
preg_match_all('/\{!!(.*?)!!\}/s', $wsBlade, $m);
$unescaped = array_map('trim', $m[1]);
sort($unescaped);
p14check($unescaped === ['$renderedCompare', '$renderedPreview'], 'workspace.blade.php keeps exact {!! !!} allowlist');

(new Filesystem)->deleteDirectory($dir);
echo "PASS {$checks}\n";
