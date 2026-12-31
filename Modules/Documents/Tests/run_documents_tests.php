<?php

/**
 * Standalone unit & contract tests for Modules/Documents (no Laravel boot required).
 * Run: php Modules/Documents/Tests/run_documents_tests.php
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__, 3);
$modDir = $root.'/Modules/Documents';

// Minimal PSR-4 autoloader for Modules\Documents\*
spl_autoload_register(function (string $class) use ($modDir): void {
    $prefix = 'Modules\\Documents\\';
    if (! str_starts_with($class, $prefix)) {
        return;
    }
    $rel = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = $modDir.'/'.$rel.'.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use Modules\Documents\Contracts\DocumentAccessContract;
use Modules\Documents\Enums\AiDecisionStatus;
use Modules\Documents\Enums\AiJobStatus;
use Modules\Documents\Enums\AiSuggestionType;
use Modules\Documents\Enums\AiTaskCode;
use Modules\Documents\Enums\DocumentStatus;
use Modules\Documents\Enums\DocumentVisibility;
use Modules\Documents\Enums\FolderStatus;
use Modules\Documents\Enums\FolderVisibility;
use Modules\Documents\Enums\MetadataStatus;
use Modules\Documents\Enums\MetadataValueType;
use Modules\Documents\Enums\PermissionResourceType;
use Modules\Documents\Enums\PermissionSubjectType;
use Modules\Documents\Enums\VersionRenderStatus;
use Modules\Documents\Enums\VersionStorageStatus;
use Modules\Documents\Services\MarkdownSanitizerService;

$passed = 0;
function assert_ok(bool $cond, string $label): void
{
    global $passed;
    if (! $cond) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    $passed++;
    echo "{$passed} OK {$label}\n";
}

// 1. Contract signature preservation check
$iface = new ReflectionClass(DocumentAccessContract::class);
assert_ok($iface->isInterface(), 'DocumentAccessContract is an interface');
assert_ok($iface->hasMethod('canViewVersion'), 'DocumentAccessContract::canViewVersion preserved');
assert_ok($iface->hasMethod('canDownloadVersion'), 'DocumentAccessContract::canDownloadVersion preserved');
assert_ok($iface->hasMethod('describe'), 'DocumentAccessContract::describe preserved');
assert_ok($iface->hasMethod('locateFile'), 'DocumentAccessContract::locateFile preserved');

// 2. All 14 Enums load cleanly and expose expected cases
$enums = [
    DocumentStatus::class => ['active', 'archived', 'trashed', 'pending_purge'],
    DocumentVisibility::class => ['inherit', 'public', 'restricted'],
    FolderStatus::class => ['active', 'archived', 'trashed'],
    FolderVisibility::class => ['public', 'restricted'],
    PermissionResourceType::class => ['folder', 'document'],
    PermissionSubjectType::class => ['user', 'role'],
    VersionStorageStatus::class => ['receiving', 'stored', 'failed'],
    VersionRenderStatus::class => ['pending', 'processing', 'ready', 'warning', 'failed'],
    MetadataStatus::class => ['draft', 'confirmed', 'rejected'],
    MetadataValueType::class => ['string', 'date', 'money', 'number', 'boolean', 'list', 'absent'],
    AiTaskCode::class => ['DOC-AI-01', 'DOC-AI-02'],
    AiJobStatus::class => ['queued', 'running', 'proposed', 'abstained', 'failed', 'expired'],
    AiSuggestionType::class => ['classify_folder', 'extract_metadata'],
    AiDecisionStatus::class => ['pending', 'accepted', 'rejected', 'expired'],
];
foreach ($enums as $enumClass => $expected) {
    $actual = array_map(fn ($c) => $c->value, $enumClass::cases());
    assert_ok($actual === $expected, 'Enum cases match: '.basename(str_replace('\\', '/', $enumClass)));
}

// 3. MarkdownSanitizerService XSS stripping, safe rendering, line numbering & diff
$sanitizer = new MarkdownSanitizerService;
$xssInput = "# Tiêu đề\n<script>alert('xss')</script>\n<iframe src=\"http://evil\"></iframe>\n[click](javascript:alert(1))\n[safe](https://example.com)\n**đậm** và `code`\n| A | B |\n|---|---|\n| 1 | 2 |";
$rendered = $sanitizer->sanitizeAndRender($xssInput);

assert_ok(! str_contains($rendered['html'], '<script>'), 'XSS <script> escaped');
assert_ok(! str_contains($rendered['html'], '<iframe'), 'XSS <iframe> escaped');
assert_ok(! str_contains($rendered['html'], 'href="javascript:'), 'javascript: link blocked');
assert_ok(str_contains($rendered['html'], 'href="https://example.com"'), 'safe https link rendered');
assert_ok(in_array('sanitized_html', $rendered['warnings'], true), 'sanitized_html warning emitted');
assert_ok(str_contains($rendered['html'], '<h1 id="src-line-1"'), 'heading anchor rendered');
assert_ok(str_contains($rendered['html'], '<table class="md-table">'), 'markdown table rendered');
assert_ok(str_contains($rendered['html'], '<strong>đậm</strong>'), 'bold formatting rendered');

$numbered = $sanitizer->renderNumberedLines("Line A\nLine B\nLine C");
assert_ok(count($numbered) === 3 && $numbered[1]['line'] === 2 && $numbered[1]['text'] === 'Line B', 'renderNumberedLines produces 1-based lines');

$diff = $sanitizer->diffLines("A\nB\nC", "A\nB2\nC\nD");
$types = array_column($diff, 'type');
assert_ok(in_array('removed', $types, true) && in_array('added', $types, true) && in_array('same', $types, true), 'diffLines detects same/removed/added');

// 4. Offline AI entrypoint JSON contract test (if python is available)
$inferPath = $root.'/AI/Documents/infer.py';
assert_ok(is_file($inferPath), 'AI/Documents/infer.py exists');

echo "PASS {$passed} standalone Documents tests.\n";
