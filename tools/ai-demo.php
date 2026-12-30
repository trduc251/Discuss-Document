<?php

// Loopback-only router. Never boot ERP, load its .env or serve files from the working directory.
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Engines\CompilerEngine;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;

if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:'.$_SERVER['SERVER_PORT']) {
    http_response_code(403);
    exit;
}
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$module = match ($path) {
    '/', '/modules/discuss/ai/demo' => 'Discuss',
    '/modules/documents/ai/demo' => 'Documents',
    default => null,
};
if (! $module || ! in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    http_response_code(404);
    exit;
}
if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== 'http://'.$_SERVER['HTTP_HOST']) {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$core = getenv('ERP_CORE') ?: dirname($root).'/PrivateCore/Runtime';
if (! is_file($core.'/vendor/autoload.php')) {
    http_response_code(500);
    exit('Chưa tìm thấy thư viện Laravel. Hãy đặt ERP_CORE trỏ tới ERP.Core đã cài Composer.');
}
require $core.'/vendor/autoload.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');
$dir = "$root/Modules/$module";
require $dir.'/Enums/AiTaskCode.php';
require $dir.($module === 'Discuss' ? '/Services/ThreadAnalyzer.php' : '/Services/DocumentAnalyzer.php');
require $dir.'/Services/AiAssistant.php';
require $dir.'/Http/Controllers/AiController.php';
$controller = $module === 'Discuss'
    ? new Modules\Discuss\Http\Controllers\AiController(new Modules\Discuss\Services\AiAssistant)
    : new Modules\Documents\Http\Controllers\AiController(new Modules\Documents\Services\AiAssistant);
$text = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['text'] ?? '') : null;
$invalid = $text !== null && (! is_string($text) || ! mb_check_encoding($text, 'UTF-8')
    || trim($text) === '' || mb_strlen($text) > 16000);
if ($invalid) {
    http_response_code(422);
}
$data = $controller->sampleData($invalid ? null : $text, $_GET['sample'] ?? null);

// Compile the same read-only sample views as ERP, never user-supplied templates.
$cache = sys_get_temp_dir().'/erp-ai-'.bin2hex(random_bytes(12));
if (! mkdir($cache, 0700)) {
    throw new RuntimeException('Không tạo được thư mục tạm.');
}
$fs = new Filesystem;
try {
    $engines = new EngineResolver;
    $engines->register('blade', fn () => new CompilerEngine(new BladeCompiler($fs, $cache), $fs));
    $views = new Factory($engines, new FileViewFinder($fs, [$dir.'/Resources/views']), new Dispatcher);
    echo $views->make('ai', $data + ['standalone' => true, 'invalid' => $invalid])->render();
} finally {
    $fs->deleteDirectory($cache);
}
