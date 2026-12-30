<?php

// php tests/documents_extended.php <ERP root>
// Extended tests for Modules/Documents (E1..E4) on SQLite in-memory.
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
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\Folder;
use Modules\Documents\Models\MetadataSchema;
use Modules\Documents\Models\MetadataValue;
use Modules\Documents\Models\Permission;
use Modules\Documents\Models\ShareLink;
use Modules\Documents\Services\DocumentAccessService;
use Modules\Documents\Services\DocxTextExtractor;
use Modules\Documents\Services\SafeMarkdownRenderer;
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
$_ENV['CACHE_PREFIX'] = $_SERVER['CACHE_PREFIX'] = 'doc_ext_';
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';

$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://127.0.0.1:8080/'));
$kernel->bootstrap();

config([
    'database.default' => 'doc_ext',
    'database.connections.doc_ext' => [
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

$dir = storage_path('framework/testing/doc-ext-'.Str::random(10));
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

$docRole = Role::create(['name' => 'team.editors', 'guard_name' => 'web']);
$docRole->syncPermissions(['access Documents']);
$memberRole = Role::create(['name' => 'doc.ext.member', 'guard_name' => 'web']);
$memberRole->syncPermissions(['access Documents']);
app(PermissionRegistrar::class)->forgetCachedPermissions();

$users = [];
foreach (['a', 'b', 'c', 'd'] as $id) {
    $u = User::create(['email' => "$id@example.test", 'name' => "User $id", 'password' => Str::random(32)]);
    if ($id === 'a') {
        $u->givePermissionTo(['access Discuss', 'access Documents']);
    }
    if ($id === 'b') {
        $u->assignRole($memberRole);
    }
    if ($id === 'd') {
        $u->assignRole($docRole);
    }
    $users[$id] = $u;
}
app(PermissionRegistrar::class)->forgetCachedPermissions();

$n = 0;
function check(bool $ok, string $label): void
{
    global $n;
    if (! $ok) {
        throw new Exception("FAIL $label");
    }
    echo ++$n." OK $label\n";
}

function send(?string $who, string $url, ?array $post = null, array $files = []): \Symfony\Component\HttpFoundation\Response
{
    global $kernel, $users;
    Auth::forgetGuards();
    if ($who) {
        Auth::setUser($users[$who]);
    }
    $r = Request::create('http://127.0.0.1:8080'.$url, $post === null ? 'GET' : 'POST', $post ?? [], [], $files, ['HTTP_ACCEPT' => 'text/html']);
    $res = $kernel->handle($r);
    $kernel->terminate($r, $res);

    return $res;
}

function hit(?string $who, string $url, ?array $post = null, int|string $code = 200, array $files = []): \Symfony\Component\HttpFoundation\Response
{
    $res = send($who, $url, $post, $files);
    $exception = $res->exception ?? null;
    if ($code === 'invalid') {
        if ($res->getStatusCode() === 302 && $exception instanceof ValidationException) {
            check(true, "rejected invalid $url");

            return $res;
        }
        throw new Exception("Expected ValidationException for $url, got ".$res->getStatusCode());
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

    return $res;
}

function fileData(string $content, string $name = 'notes.txt'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

function buildDocxTemp(string $documentXml, ?string $contentTypesXml = null, ?array $extraEntries = []): string
{
    $path = tempnam(sys_get_temp_dir(), 'dd_test_docx_').'.docx';
    $zip = new ZipArchive;
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Cannot create test docx');
    }
    $ct = $contentTypesXml ?? '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>';
    $zip->addFromString('[Content_Types].xml', $ct);
    $zip->addFromString('word/document.xml', $documentXml);
    foreach (($extraEntries ?? []) as $name => $data) {
        $zip->addFromString($name, $data);
    }
    $zip->close();

    return $path;
}

$f = '/modules/documents';
$aId = (int) $users['a']->id;
$bId = (int) $users['b']->id;
$dId = (int) $users['d']->id;
$access = app(DocumentAccessService::class);
$extractor = app(DocxTextExtractor::class);
$renderer = app(SafeMarkdownRenderer::class);

// Contract surface unchanged
$contractMethods = array_map(fn ($m) => $m->getName(), (new ReflectionClass(DocumentAccessContract::class))->getMethods());
sort($contractMethods);
check($contractMethods === ['canDownloadVersion', 'canViewVersion', 'describe', 'locateFile'], 'DocumentAccessContract signature unchanged');

// Blade unescaped output audit: only $renderedPreview and $renderedCompare allowed
$workspaceBlade = file_get_contents($root.'/Modules/Documents/Resources/views/workspace.blade.php');
preg_match_all('/\{!!(.*?)!!\}/s', $workspaceBlade, $bladeMatches);
$unescaped = array_map('trim', $bladeMatches[1]);
check($unescaped === ['$renderedPreview', '$renderedCompare'], 'workspace.blade.php only uses {!! !!} for SafeMarkdownRenderer outputs');

// =========================================================================
// E1: Safe Markdown preview & pure-PHP DOCX extraction
// =========================================================================
hit('a', $f.'/folders', ['name' => 'RootA'], 302);
hit('a', $f.'/folders', ['name' => 'RootB'], 302);
$folderA = Folder::where('name', 'RootA')->firstOrFail();
$folderB = Folder::where('name', 'RootB')->firstOrFail();

$mdPayload = implode("\n", [
    '# Tiêu đề chính',
    '',
    'Đoạn **đậm** và [An toàn](https://example.org/guide)',
    '',
    '| Cột 1 | Cột 2 |',
    '| --- | --- |',
    '| A | B |',
    '',
    '<script>alert(1)</script>',
    '',
    '<img src="https://evil.example/raw.png" onerror="alert(2)">',
    '',
    '<svg onload="alert(3)"></svg>',
    '',
    '<iframe src="https://evil.example/frame"></iframe>',
    '',
    '![tracker](https://tracker.example/pixel.png)',
    '![http-img](http://tracker.example/http.png)',
    '![data-img](data:image/svg+xml;base64,PHN2Zy8+)',
    '![js-img](javascript:alert(5))',
    '![proto-rel](//tracker.example/proto.png)',
    '![<script>altxss</script>](https://evil.example/alt.png)',
    '[js-link](javascript:alert(6))',
    '[vbs-link](vbscript:msgbox(7))',
    '[data-link](data:text/html,<script>alert(8)</script>)',
    '[entity-js](java&#x09;script:alert(9))',
    '[proto-link](//evil.example/phish)',
    '- [x] Xong',
]);

hit('a', $f.'/upload', ['title' => 'MD Safety', 'folder' => $folderA->id, 'request_id' => (string) Str::uuid()], 302, ['file' => fileData($mdPayload, 'guide.md')]);
$mdDoc = Document::where('title', 'MD Safety')->firstOrFail();
$mdHtml = hit('a', $f.'?document='.$mdDoc->id)->getContent();
check(str_contains($mdHtml, '<h1>Tiêu đề chính</h1>') && str_contains($mdHtml, '<strong>đậm</strong>'), 'E1 Markdown renders headings and bold');
check(str_contains($mdHtml, '<table>') && str_contains($mdHtml, 'href="https://example.org/guide"') && str_contains($mdHtml, 'rel="noopener noreferrer nofollow"'), 'E1 Markdown renders GFM table and safe link');
check(str_contains($mdHtml, '[Ảnh ngoài đã chặn: tracker]'), 'E1 Markdown blocks https image');
check(str_contains($mdHtml, '[Ảnh ngoài đã chặn: http-img]'), 'E1 Markdown blocks http image');
check(str_contains($mdHtml, '[Ảnh ngoài đã chặn: data-img]'), 'E1 Markdown blocks data URI image');
check(str_contains($mdHtml, '[Ảnh ngoài đã chặn: js-img]'), 'E1 Markdown blocks javascript URI image');
check(str_contains($mdHtml, '[Ảnh ngoài đã chặn: proto-rel]'), 'E1 Markdown blocks protocol-relative image');
check(str_contains($mdHtml, '&lt;script&gt;altxss&lt;/script&gt;'), 'E1 Markdown escapes script in image alt');
check(! str_contains(strtolower($mdHtml), '<img'), 'E1 Markdown emits zero <img> tags');
check(! str_contains(strtolower($mdHtml), '<script') && ! str_contains(strtolower($mdHtml), '<svg') && ! str_contains(strtolower($mdHtml), '<iframe'), 'E1 Markdown strips script/svg/iframe');
check(! str_contains(strtolower($mdHtml), 'onerror=') && ! str_contains(strtolower($mdHtml), 'onload='), 'E1 Markdown strips event handlers');
check(! str_contains(strtolower($mdHtml), 'javascript:') && ! str_contains(strtolower($mdHtml), 'vbscript:') && ! str_contains(strtolower($mdHtml), 'data:text/html') && ! str_contains(strtolower($mdHtml), 'data:image/'), 'E1 Markdown removes unsafe URI schemes');
check(! str_contains($mdHtml, 'tracker.example') && ! str_contains($mdHtml, 'evil.example'), 'E1 Markdown blocks all external image/iframe egress URLs');
// Double-check direct renderer handles empty alt cleanly
$directEmpty = trim($renderer->render('![](https://evil.example/pixel.gif)'));
check($directEmpty === '<p>[Ảnh ngoài đã chặn: không có mô tả]</p>', 'E1 SafeMarkdownRenderer handles empty alt safely');

// TXT file stays escaped <pre>, not rendered as Markdown
hit('a', $f.'/upload', ['title' => 'Plain Text', 'folder' => $folderA->id, 'request_id' => (string) Str::uuid()], 302, ['file' => fileData("# NotHeading\n<script>badtxt()</script>", 'plain.txt')]);
$txtDoc = Document::where('title', 'Plain Text')->firstOrFail();
$txtHtml = hit('a', $f.'?document='.$txtDoc->id)->getContent();
check(str_contains($txtHtml, '<pre># NotHeading') && ! str_contains($txtHtml, '<h1>NotHeading</h1>') && ! str_contains($txtHtml, '<script>badtxt()'), 'E1 TXT preview remains escaped pre block');

// Valid DOCX upload & extraction
$docxXml = '<?xml version="1.0" encoding="UTF-8"?>'
    .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
    .'<w:p><w:r><w:t>Xin chào DOCX</w:t><w:tab/><w:t>Cột 2</w:t><w:br/><w:t>Dòng mới</w:t></w:r></w:p>'
    .'<w:p><w:r><w:t>Đoạn hai</w:t></w:r><w:del><w:r><w:delText>Bỏ qua</w:delText></w:r></w:del></w:p>'
    .'</w:body></w:document>';
$validDocx = buildDocxTemp($docxXml);
$docxFile = new UploadedFile($validDocx, 'report.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
hit('a', $f.'/upload', ['title' => 'DOCX Report', 'folder' => $folderA->id, 'request_id' => (string) Str::uuid()], 302, ['file' => $docxFile]);
$docxDoc = Document::where('title', 'DOCX Report')->firstOrFail();
$docxVer = DocumentVersion::findOrFail($docxDoc->current_version_id);
check($docxVer->render_status->value === 'ready' && $docxVer->parser_version === 'docx-php-v1', 'E1 valid DOCX extracted by RenderText');
$docxHtml = hit('a', $f.'?document='.$docxDoc->id)->getContent();
check(str_contains($docxHtml, '<pre>Xin chào DOCX') && str_contains($docxHtml, "Cột 2\nDòng mới\nĐoạn hai") && ! str_contains($docxHtml, 'Bỏ qua'), 'E1 DOCX preview preserves paragraphs/tabs/breaks and skips delText');
@unlink($validDocx);

// Reject fake DOCX (plain text bytes)
hit('a', $f.'/upload', ['title' => 'FakeDocx', 'folder' => $folderA->id, 'request_id' => (string) Str::uuid()], 'invalid', ['file' => fileData('not a zip', 'fake.docx')]);

// Reject ZIP missing word/document.xml renamed to .docx
$badZipPath = tempnam(sys_get_temp_dir(), 'dd_badzip_').'.docx';
$bz = new ZipArchive;
$bz->open($badZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$bz->addFromString('hello.txt', 'just a zip');
$bz->close();
hit('a', $f.'/upload', ['title' => 'ZipAsDocx', 'folder' => $folderA->id, 'request_id' => (string) Str::uuid()], 'invalid', ['file' => new UploadedFile($badZipPath, 'missing.docx', 'application/zip', null, true)]);
@unlink($badZipPath);

// Reject .zip disguised as .txt
$realZipPath = tempnam(sys_get_temp_dir(), 'dd_realzip_').'.txt';
$rz = new ZipArchive;
$rz->open($realZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$rz->addFromString('a.txt', 'abc');
$rz->close();
hit('a', $f.'/upload', ['title' => 'ZipAsTxt', 'folder' => $folderA->id, 'request_id' => (string) Str::uuid()], 'invalid', ['file' => new UploadedFile($realZipPath, 'smuggled.txt', 'application/zip', null, true)]);
@unlink($realZipPath);

// Reject .docm macro file
$docmPath = buildDocxTemp($docxXml);
hit('a', $f.'/upload', ['title' => 'MacroFile', 'folder' => $folderA->id, 'request_id' => (string) Str::uuid()], 'invalid', ['file' => new UploadedFile($docmPath, 'macro.docm', 'application/vnd.ms-word.document.macroEnabled.12', null, true)]);
@unlink($docmPath);

// Reject .docx containing vbaProject.bin
$vbaDocx = buildDocxTemp($docxXml, null, ['word/vbaProject.bin' => 'macro-bytes']);
hit('a', $f.'/upload', ['title' => 'VbaDocx', 'folder' => $folderA->id, 'request_id' => (string) Str::uuid()], 'invalid', ['file' => new UploadedFile($vbaDocx, 'sneaky.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true)]);
@unlink($vbaDocx);

// Reject .docx declaring macroEnabled in [Content_Types].xml
$macroCt = '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.ms-word.document.macroEnabled.main+xml"/></Types>';
$macroCtDocx = buildDocxTemp($docxXml, $macroCt);
hit('a', $f.'/upload', ['title' => 'MacroCtDocx', 'folder' => $folderA->id, 'request_id' => (string) Str::uuid()], 'invalid', ['file' => new UploadedFile($macroCtDocx, 'macroct.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true)]);
@unlink($macroCtDocx);

// Reject DOCX zip bomb (> 5 MB decompressed word/document.xml)
$bombXml = '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>'
    .str_repeat('A', 5 * 1024 * 1024 + 1024)
    .'</w:t></w:r></w:p></w:body></w:document>';
$bombDocx = buildDocxTemp($bombXml);
hit('a', $f.'/upload', ['title' => 'BombDocx', 'folder' => $folderA->id, 'request_id' => (string) Str::uuid()], 'invalid', ['file' => new UploadedFile($bombDocx, 'bomb.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true)]);
$bombThrew = false;
try {
    $extractor->extractText($bombDocx);
} catch (RuntimeException $e) {
    $bombThrew = str_contains($e->getMessage(), '5 MB');
}
check($bombThrew, 'E1 DocxTextExtractor rejects zip bomb > 5 MB');
@unlink($bombDocx);

// Reject DOCX with XXE / DOCTYPE declaration
$xxeXml = '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>&xxe;</w:t></w:r></w:p></w:body></w:document>';
$xxeDocx = buildDocxTemp($xxeXml);
$xxeThrew = false;
try {
    $extractor->extractText($xxeDocx);
} catch (RuntimeException) {
    $xxeThrew = true;
}
check($xxeThrew, 'E1 DocxTextExtractor blocks DOCTYPE/ENTITY XXE');
@unlink($xxeDocx);

// Honest PDF message
$pdfBytes = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
hit('a', $f.'/upload', ['title' => 'PDF Note', 'folder' => $folderA->id, 'request_id' => (string) Str::uuid()], 302, ['file' => UploadedFile::fake()->createWithContent('scan.pdf', $pdfBytes)]);
$pdfDoc = Document::where('title', 'PDF Note')->firstOrFail();
$pdfVer = DocumentVersion::findOrFail($pdfDoc->current_version_id);
check($pdfVer->render_status->value === 'warning' && $pdfVer->render_error === 'Chưa có bộ đọc PDF/OCR cục bộ; chỉ lưu bản gốc.', 'E1 PDF shows honest no-OCR message');

// =========================================================================
// E2: Share Links (doc_share_links)
// =========================================================================
$expFuture = now()->addDays(2)->format('Y-m-d H:i:s');
$expPast = now()->subDay()->format('Y-m-d H:i:s');

// Non-owner cannot create share link
hit('b', $f.'/share-links', ['document' => $txtDoc->id, 'allowed_actions' => 'view', 'expires_at' => $expFuture], 404);
// Invalid expiry and actions
hit('a', $f.'/share-links', ['document' => $txtDoc->id, 'allowed_actions' => 'view', 'expires_at' => $expPast], 'invalid');
hit('a', $f.'/share-links', ['document' => $txtDoc->id, 'allowed_actions' => 'download', 'expires_at' => $expFuture], 'invalid');
hit('a', $f.'/share-links', ['document' => $txtDoc->id, 'allowed_actions' => ['view', 'delete'], 'expires_at' => $expFuture], 'invalid');
// Cross-document version_id rejected
hit('a', $f.'/share-links', ['document' => $txtDoc->id, 'version_id' => $mdDoc->current_version_id, 'allowed_actions' => 'view', 'expires_at' => $expFuture], 404);
// Stale row_version rejected
hit('a', $f.'/share-links', ['document' => $txtDoc->id, 'allowed_actions' => 'view', 'expires_at' => $expFuture, 'row_version' => 999], 409);

// Create view-only share link on mdDoc
$createRes = hit('a', $f.'/share-links', ['document' => $mdDoc->id, 'allowed_actions' => 'view', 'expires_at' => $expFuture, 'row_version' => $mdDoc->row_version], 302);
$flashedUrl = session('share_link_url');
check(is_string($flashedUrl) && str_contains($flashedUrl, '/modules/documents/s/'), 'E2 share link URL flashed once');
preg_match('#/modules/documents/s/([a-f0-9]{64})$#', $flashedUrl, $tokMatch);
$plainToken = $tokMatch[1] ?? '';
check(strlen($plainToken) === 64, 'E2 plain token is 64-char hex');

$linkRow = ShareLink::where('document_id', $mdDoc->id)->latest('id')->firstOrFail();
check($linkRow->token_hash === hash('sha256', $plainToken), 'E2 DB stores SHA-256 hash only');
check(! str_contains(json_encode(DB::table('doc_audit_logs')->get()), $plainToken), 'E2 audit logs never store plaintext token');
$firstOwnerHtml = hit('a', $f.'?document='.$mdDoc->id)->getContent();
check(str_contains($firstOwnerHtml, $plainToken) && ! str_contains($firstOwnerHtml, $linkRow->token_hash), 'E2 first owner load flashes share URL once without token_hash');
$secondOwnerHtml = hit('a', $f.'?document='.$mdDoc->id)->getContent();
check(! str_contains($secondOwnerHtml, $plainToken) && ! str_contains($secondOwnerHtml, $linkRow->token_hash), 'E2 subsequent owner HTML never leaks token or token_hash');

// Auth gates (G0: no anonymous access)
hit(null, '/modules/documents/s/'.$plainToken, null, 302);
hit('c', '/modules/documents/s/'.$plainToken, null, 403);
hit('b', '/modules/documents/s/not-hex', null, 404);
hit('b', '/modules/documents/s/'.str_repeat('0', 64), null, 404);

// User B (no ACL) can redeem valid view link; safe Markdown rendered; download blocked
$redeemHtml = hit('b', '/modules/documents/s/'.$plainToken)->getContent();
check(str_contains($redeemHtml, 'MD Safety') && str_contains($redeemHtml, '[Ảnh ngoài đã chặn: tracker]') && ! str_contains(strtolower($redeemHtml), '<script'), 'E2 share link renders safe Markdown');
check(! str_contains($redeemHtml, '?download=1'), 'E2 view-only link hides download button');
hit('b', '/modules/documents/s/'.$plainToken.'?download=1', null, 403);

// Create view,download link on txtDoc
hit('a', $f.'/share-links', ['document' => $txtDoc->id, 'allowed_actions' => 'view,download', 'expires_at' => $expFuture], 302);
$dlUrl = session('share_link_url');
preg_match('#/modules/documents/s/([a-f0-9]{64})$#', $dlUrl, $dlMatch);
$dlToken = $dlMatch[1];
$dlRes = hit('b', '/modules/documents/s/'.$dlToken.'?download=1', null, 200);
$cc = strtolower((string) $dlRes->headers->get('Cache-Control'));
check(str_contains($cc, 'private') && str_contains($cc, 'no-store') && $dlRes->headers->get('X-Content-Type-Options') === 'nosniff', 'E2 share download sets private no-store nosniff headers');
check(! str_contains(json_encode(DB::table('doc_audit_logs')->get()), $dlToken), 'E2 download audit never logs plaintext token');

// Revoked link -> 410 without leaking title
hit('a', $f.'/share-links/revoke', ['document' => $mdDoc->id, 'share_link' => $linkRow->id, 'reason' => 'compromised'], 302);
$revokedRes = hit('b', '/modules/documents/s/'.$plainToken, null, 410);
check(! str_contains($revokedRes->getContent(), 'MD Safety'), 'E2 revoked link 410 does not leak title');

// Expired link -> 410 without leaking title
$dlLinkRow = ShareLink::where('token_hash', hash('sha256', $dlToken))->firstOrFail();
$dlLinkRow->forceFill(['expires_at' => now()->subMinute()])->save();
$expiredRes = hit('b', '/modules/documents/s/'.$dlToken, null, 410);
check(! str_contains($expiredRes->getContent(), 'Plain Text'), 'E2 expired link 410 does not leak title');

// Trashed document link -> 410
$dlLinkRow->forceFill(['expires_at' => now()->addDay()])->save();
$txtDoc->forceFill(['status' => 'trashed'])->save();
$trashedRes = hit('b', '/modules/documents/s/'.$dlToken, null, 410);
check(! str_contains($trashedRes->getContent(), 'Plain Text'), 'E2 trashed document link returns 410');
$txtDoc->forceFill(['status' => 'active'])->save();

// Module disabled -> 404
DB::table('system_modules')->where('code', 'Documents')->update(['enabled' => false]);
hit('b', '/modules/documents/s/'.$dlToken, null, 404);
DB::table('system_modules')->where('code', 'Documents')->update(['enabled' => true]);

// =========================================================================
// E3: Metadata Schemas & Values CRUD
// =========================================================================
hit('a', $f.'/metadata/schemas', ['code' => 'bad_type', 'name' => 'Bad', 'fields_json' => json_encode([['key' => 'x', 'label' => 'X', 'type' => 'xml']])], 'invalid');
hit('a', $f.'/metadata/schemas', ['code' => 'dup_key', 'name' => 'Dup', 'fields_json' => json_encode([
    ['key' => 'a', 'label' => 'A', 'type' => 'string'],
    ['key' => 'a', 'label' => 'A2', 'type' => 'number'],
])], 'invalid');

$schemaFields = [
    ['key' => 'title_code', 'label' => 'Mã hồ sơ', 'type' => 'string', 'required' => true],
    ['key' => 'amount', 'label' => 'Số tiền', 'type' => 'number', 'required' => true],
    ['key' => 'issued_date', 'label' => 'Ngày phát hành', 'type' => 'date', 'required' => true],
    ['key' => 'approved', 'label' => 'Đã duyệt', 'type' => 'boolean', 'required' => true],
    ['key' => 'tags', 'label' => 'Thẻ', 'type' => 'list', 'required' => false],
];
hit('a', $f.'/metadata/schemas', ['code' => 'invoice.v1', 'name' => 'Hóa đơn', 'fields_json' => json_encode($schemaFields)], 302);
$schema = MetadataSchema::where('code', 'invoice.v1')->firstOrFail();
check($schema->is_active === true && $schema->approved_by === null, 'E3 schema created active with approved_by=null (G0)');

// Non-owner cannot save metadata values
hit('b', $f.'/metadata/values', ['document' => $txtDoc->id, 'version_id' => $txtDoc->current_version_id, 'schema_id' => $schema->id, 'values' => ['title_code' => 'X']], 404);
// Cross-document version rejected
hit('a', $f.'/metadata/values', ['document' => $txtDoc->id, 'version_id' => $mdDoc->current_version_id, 'schema_id' => $schema->id, 'values' => ['title_code' => 'X']], 404);
// Stale row_version rejected
hit('a', $f.'/metadata/values', ['document' => $txtDoc->id, 'version_id' => $txtDoc->current_version_id, 'schema_id' => $schema->id, 'values' => ['title_code' => 'X'], 'row_version' => 999], 409);

// Strict type validation failures
$baseMeta = ['document' => $txtDoc->id, 'version_id' => $txtDoc->current_version_id, 'schema_id' => $schema->id];
hit('a', $f.'/metadata/values', $baseMeta + ['values' => ['title_code' => 'INV-1', 'amount' => 'abc', 'issued_date' => '2026-05-01', 'approved' => 'true']], 'invalid');
hit('a', $f.'/metadata/values', $baseMeta + ['values' => ['title_code' => 'INV-1', 'amount' => 100, 'issued_date' => '2026-02-30', 'approved' => 'true']], 'invalid');
hit('a', $f.'/metadata/values', $baseMeta + ['values' => ['title_code' => 'INV-1', 'amount' => 100, 'issued_date' => '2026-05-01', 'approved' => 'yes']], 'invalid');
hit('a', $f.'/metadata/values', $baseMeta + ['values' => ['title_code' => 'INV-1', 'amount' => 100, 'issued_date' => '2026-05-01', 'approved' => 'false', 'unknown' => 'bad']], 'invalid');
hit('a', $f.'/metadata/values', $baseMeta + ['values' => ['title_code' => 'INV-1', 'amount' => 100, 'issued_date' => '2026-05-01']], 'invalid'); // missing required approved

// Valid save including number 0 and boolean false
$rvBeforeMeta = (int) Document::findOrFail($txtDoc->id)->row_version;
hit('a', $f.'/metadata/values', $baseMeta + ['row_version' => $rvBeforeMeta, 'values' => [
    'title_code' => 'INV-001',
    'amount' => '0',
    'issued_date' => '2026-05-01',
    'approved' => 'false',
    'tags' => 'urgent, finance',
]], 302);
check((int) Document::findOrFail($txtDoc->id)->row_version === $rvBeforeMeta + 1, 'E3 saving metadata increments doc row_version');
check(MetadataValue::where(['version_id' => $txtDoc->current_version_id, 'schema_id' => $schema->id, 'status' => 'confirmed'])->count() === 5, 'E3 saved 5 confirmed metadata values');

// Upsert overwrites cleanly without duplicate error
hit('a', $f.'/metadata/values', $baseMeta + ['values' => ['title_code' => 'INV-002', 'amount' => 250.5, 'tags' => ['q2', 'audited']]], 302);
check(MetadataValue::where(['version_id' => $txtDoc->current_version_id, 'schema_id' => $schema->id])->count() === 5, 'E3 upsert respects uq_doc_meta_ver_sch_fld');
$mvCode = MetadataValue::where(['version_id' => $txtDoc->current_version_id, 'field_key' => 'title_code'])->firstOrFail();
$mvBool = MetadataValue::where(['version_id' => $txtDoc->current_version_id, 'field_key' => 'approved'])->firstOrFail();
check($mvCode->value_json === ['value' => 'INV-002'] && $mvCode->updated_by === $aId && $mvBool->value_json === ['value' => false], 'E3 metadata typed values and updated_by accurate');

// Viewer sees confirmed only, never draft
MetadataValue::forceCreate([
    'document_id' => $txtDoc->id,
    'version_id' => $txtDoc->current_version_id,
    'schema_id' => $schema->id,
    'field_key' => 'draft_secret',
    'value_type' => 'string',
    'value_json' => ['value' => 'HIDDEN_DRAFT_VAL'],
    'status' => 'draft',
]);
hit('a', $f.'/access', ['document' => $txtDoc->id, 'email' => 'b@example.test'], 302);
$viewerHtml = hit('b', $f.'?document='.$txtDoc->id)->getContent();
check(str_contains($viewerHtml, 'INV-002') && ! str_contains($viewerHtml, 'HIDDEN_DRAFT_VAL') && ! str_contains($viewerHtml, 'Lưu metadata'), 'E3 viewer sees confirmed metadata only without edit form');
hit('a', $f.'/access', ['document' => $txtDoc->id, 'revoke' => $bId], 302);

// Disable schema blocks metadata value writes
hit('a', $f.'/metadata/schemas', ['schema_id' => $schema->id, 'is_active' => 0], 302);
hit('a', $f.'/metadata/values', $baseMeta + ['values' => ['title_code' => 'INV-003']], 'invalid');

// =========================================================================
// E4: Role-based ACL + Contributor (upload) + Move tuple check + LIKE escape + Audit viewer
// =========================================================================
// Invalid role / action rejected
hit('a', $f.'/folders/access', ['folder' => $folderA->id, 'subject_type' => 'role', 'role' => 'ghost.role'], 'invalid');
hit('a', $f.'/access', ['document' => $txtDoc->id, 'subject_type' => 'role', 'role' => 'team.editors', 'actions' => ['view', 'delete']], 'invalid');

// Grant role team.editors view+download on folderA -> user D gains access immediately
hit('a', $f.'/folders/access', ['folder' => $folderA->id, 'subject_type' => 'role', 'role' => 'team.editors'], 302);
hit('d', $f.'?folder='.$folderA->id, null, 200);
hit('d', $f.'?document='.$txtDoc->id, null, 200);
hit('d', $f.'/versions/'.$txtDoc->current_version_id, null, 200);

// Remove role from user D -> access immediately lost (no stale cache)
$users['d']->removeRole($docRole);
check($access->canAccessDocument($dId, $txtDoc, 'view') === false, 'E4 removing role revokes access immediately without stale cache');
$users['d']->assignRole($docRole);
check($access->canAccessDocument($dId, $txtDoc, 'view') === true, 'E4 reassigning role restores access immediately');

// Revoke role grant via revoke_subject_type/id
hit('a', $f.'/folders/access', ['folder' => $folderA->id, 'revoke_subject_type' => 'role', 'revoke_subject_id' => 'team.editors'], 302);
hit('d', $f.'?document='.$txtDoc->id, null, 404);

// Contributor (view + upload, NO download) on txtDoc
hit('a', $f.'/access', ['document' => $txtDoc->id, 'email' => 'b@example.test', 'actions' => ['view', 'upload']], 302);
check($access->canUploadVersion($bId, $txtDoc->id) === true, 'E4 canUploadVersion true for contributor');
hit('b', $f.'?document='.$txtDoc->id, null, 200);
hit('b', $f.'/versions/'.$txtDoc->current_version_id, null, 404); // no download permission
$rvContrib = (int) Document::findOrFail($txtDoc->id)->row_version;
hit('b', $f.'/upload', ['document' => $txtDoc->id, 'row_version' => $rvContrib, 'request_id' => (string) Str::uuid(), 'note' => 'Contributor v2'], 302, ['file' => fileData('Contrib version 2', 'v2.txt')]);
$txtDoc->refresh();
$lastUploadAudit = DB::table('doc_audit_logs')->where(['entity_type' => 'document', 'entity_id' => $txtDoc->id, 'action' => 'upload'])->latest('id')->first();
check($txtDoc->versions()->count() === 2 && str_contains((string) $lastUploadAudit->after_state, '"as_contributor":true'), 'E4 contributor upload creates new version and flags audit');

// Contributor denied all destructive / owner-only actions
hit('b', $f.'/trash', ['document' => $txtDoc->id, 'reason' => 'bad'], 404);
hit('b', $f.'/archive', ['document' => $txtDoc->id, 'archived' => 1], 404);
hit('b', $f.'/move', ['document' => $txtDoc->id, 'target' => $folderB->id], 404);
hit('b', $f.'/access', ['document' => $txtDoc->id, 'email' => 'd@example.test'], 404);
hit('b', $f.'/current', ['document' => $txtDoc->id, 'version' => 1], 404);
hit('b', $f.'/metadata/values', $baseMeta + ['values' => ['title_code' => 'HACK']], 404);
hit('b', $f.'/share-links', ['document' => $txtDoc->id, 'allowed_actions' => 'view', 'expires_at' => $expFuture], 404);
hit('b', $f.'/retention', ['document' => $txtDoc->id, 'retention_hold' => 1, 'reason' => 'bad'], 404);
hit('b', $f.'/restore', ['document' => $txtDoc->id], 404);
hit('b', $f.'/purge-request', ['document' => $txtDoc->id], 404);

// Upload-only contributor (no view/download) can upload but cannot view/download
hit('a', $f.'/access', ['document' => $txtDoc->id, 'email' => 'b@example.test', 'actions' => ['upload']], 302);
hit('b', $f.'?document='.$txtDoc->id, null, 404);
hit('b', $f.'/upload', ['document' => $txtDoc->id, 'request_id' => (string) Str::uuid(), 'note' => 'Upload-only v3'], 302, ['file' => fileData('v3', 'v3.txt')]);
check($txtDoc->versions()->count() === 3, 'E4 upload-only contributor can add version');

// Contributor cannot upload to archived doc; archiving revokes role & user grants
hit('a', $f.'/access', ['document' => $txtDoc->id, 'subject_type' => 'role', 'role' => 'team.editors', 'actions' => ['view', 'upload']], 302);
hit('a', $f.'/archive', ['document' => $txtDoc->id, 'archived' => 1], 302);
check(Permission::where(['resource_type' => 'document', 'resource_id' => $txtDoc->id])->whereNull('revoked_at')->count() === 0, 'E4 archive revokes both user and role grants');
hit('b', $f.'/upload', ['document' => $txtDoc->id, 'request_id' => (string) Str::uuid(), 'note' => 'fail'], 404, ['file' => fileData('fail', 'f.txt')]);
hit('a', $f.'/archive', ['document' => $txtDoc->id, 'archived' => 0], 302);

// Move() action-level tuple check (user already has view; target folder grants download)
hit('a', $f.'/access', ['document' => $txtDoc->id, 'email' => 'b@example.test', 'actions' => ['view']], 302);
hit('a', $f.'/folders/access', ['folder' => $folderB->id, 'email' => 'b@example.test', 'actions' => ['view', 'download']], 302);
hit('a', $f.'/move', ['document' => $txtDoc->id, 'target' => $folderB->id], 'invalid');
hit('a', $f.'/move', ['document' => $txtDoc->id, 'target' => $folderB->id, 'confirm_acl' => 1], 302);
$moveAudit = DB::table('doc_audit_logs')->where(['entity_type' => 'document', 'entity_id' => $txtDoc->id, 'action' => 'move'])->latest('id')->first();
check(str_contains((string) $moveAudit->after_state, '"user:'.$bId.':download"'), 'E4 move checks action-level grant tuples and audits effective_grants');

// Move() role-level tuple check
hit('a', $f.'/folders/access', ['folder' => $folderA->id, 'subject_type' => 'role', 'role' => 'team.editors', 'actions' => ['view']], 302);
hit('a', $f.'/move', ['document' => $txtDoc->id, 'target' => $folderA->id], 'invalid');
hit('a', $f.'/move', ['document' => $txtDoc->id, 'target' => $folderA->id, 'confirm_acl' => 1], 302);
$moveRoleAudit = DB::table('doc_audit_logs')->where(['entity_type' => 'document', 'entity_id' => $txtDoc->id, 'action' => 'move'])->latest('id')->first();
check(str_contains((string) $moveRoleAudit->after_state, '"role:team.editors:view"'), 'E4 move checks role grant tuples');

// SQL LIKE wildcard escaping (%, _, !)
foreach (['100% Real', 'item_one', 'itemXone', 'bang!mark'] as $t) {
    hit('a', $f.'/upload', ['title' => $t, 'folder' => $folderA->id, 'request_id' => (string) Str::uuid()], 302, ['file' => fileData($t, 'w.txt')]);
}
$qPct = hit('a', $f.'?q='.urlencode('%'))->getContent();
check(str_contains($qPct, '<b>100% Real</b>') && ! str_contains($qPct, '<b>itemXone</b>'), 'E4 LIKE escapes % wildcard literally');
$qUnder = hit('a', $f.'?q='.urlencode('item_one'))->getContent();
check(str_contains($qUnder, '<b>item_one</b>') && ! str_contains($qUnder, '<b>itemXone</b>'), 'E4 LIKE escapes _ wildcard literally');
$qBang = hit('a', $f.'?q='.urlencode('!'))->getContent();
check(str_contains($qBang, '<b>bang!mark</b>') && ! str_contains($qBang, '<b>itemXone</b>'), 'E4 LIKE escapes ! escape char literally');

// Owner-only audit viewer (capped at 30 rows)
for ($i = 0; $i < 35; $i++) {
    DB::table('doc_audit_logs')->insert([
        'entity_type' => 'document',
        'entity_id' => $txtDoc->id,
        'actor_id' => $aId,
        'action' => 'synthetic_event_'.$i,
        'after_state' => json_encode(['i' => $i]),
        'created_at' => now(),
    ]);
}
$ownerAuditHtml = hit('a', $f.'?document='.$txtDoc->id)->getContent();
check(str_contains($ownerAuditHtml, 'Nhật ký kiểm toán (chỉ chủ sở hữu)') && str_contains($ownerAuditHtml, 'synthetic_event_34') && ! str_contains($ownerAuditHtml, 'synthetic_event_0'), 'E4 owner audit viewer shows latest 30 rows only');
$nonOwnerAuditHtml = hit('b', $f.'?document='.$txtDoc->id)->getContent();
check(! str_contains($nonOwnerAuditHtml, 'Nhật ký kiểm toán (chỉ chủ sở hữu)') && ! str_contains($nonOwnerAuditHtml, 'synthetic_event_34'), 'E4 audit viewer hidden from non-owner');

echo "PASS $n\n";
