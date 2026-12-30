<?php

// Shared test bootstrap for Discuss MF-01..MF-05 tests. SQLite in-memory only.
if (PHP_SAPI !== 'cli') {
    exit;
}

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
$connName = 'dd_dsc_mf_'.Str::random(6);
$_ENV['CACHE_STORE'] = $_SERVER['CACHE_STORE'] = 'array';
$_ENV['CACHE_PREFIX'] = $_SERVER['CACHE_PREFIX'] = 'dd_mf_';
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://127.0.0.1:8080/'));
$kernel->bootstrap();
config([
    'database.default' => $connName,
    "database.connections.{$connName}" => [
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
$dir = storage_path('framework/testing/dd-mf-'.Str::random(10));
config(['filesystems.disks.local.root' => $dir]);
Storage::forgetDisk('local');
register_shutdown_function(function () use ($dir): void {
    if (is_dir($dir)) {
        (new Filesystem)->deleteDirectory($dir);
    }
});
if (Artisan::call('migrate', ['--seed' => true, '--force' => true]) !== 0) {
    throw new Exception(Artisan::output());
}

$users = [];
$discussRole = Role::create(['name' => 'demo.dsc.mf', 'guard_name' => 'web']);
$discussRole->syncPermissions(['access Discuss', 'access Documents']);
app(PermissionRegistrar::class)->forgetCachedPermissions();

foreach (['a', 'b', 'c', 'd', 'e'] as $id) {
    $u = User::create(['email' => "{$id}@example.test", 'name' => "User {$id}", 'password' => Str::random(32)]);
    if ($id === 'a' || $id === 'b' || $id === 'd') {
        $u->assignRole($discussRole);
    }
    if ($id === 'e') {
        $u->givePermissionTo(['access Discuss']);
    }
    // User 'c' has NO Discuss permission
    $users[$id] = $u;
}

$n = 0;
$lastResponse = null;

function check(bool $ok, string $label): void
{
    global $n;
    if (! $ok) {
        throw new Exception("FAIL $label");
    }
    echo ++$n." OK $label\n";
}

function api(?string $who, string $method, string $url, array $data = [], ?int $expectedStatus = 200, array $files = []): array
{
    global $kernel, $users, $lastResponse;
    Auth::forgetGuards();
    if ($who !== null) {
        Auth::setUser($users[$who]);
    }
    $r = Request::create(
        'http://127.0.0.1:8080'.$url,
        strtoupper($method),
        $data,
        [],
        $files,
        ['HTTP_ACCEPT' => 'application/json']
    );
    $res = $kernel->handle($r);
    $kernel->terminate($r, $res);
    $lastResponse = $res;

    if ($expectedStatus !== null && $res->getStatusCode() !== $expectedStatus) {
        throw new Exception(sprintf(
            'Expected HTTP %d for %s %s %s, got %d. Body: %s',
            $expectedStatus,
            $who ?? 'guest',
            $method,
            $url,
            $res->getStatusCode(),
            substr((string) $res->getContent(), 0, 500)
        ));
    }
    check(true, sprintf('%s %s %s -> %d', $who ?? 'guest', $method, $url, $res->getStatusCode()));

    $decoded = json_decode((string) $res->getContent(), true);

    return is_array($decoded) ? $decoded : ['_raw' => (string) $res->getContent()];
}

function html(?string $who, string $method, string $url, array $data = [], ?int $expectedStatus = 200, array $files = []): string
{
    global $kernel, $users, $lastResponse;
    Auth::forgetGuards();
    if ($who !== null) {
        Auth::setUser($users[$who]);
    }
    $r = Request::create(
        'http://127.0.0.1:8080'.$url,
        strtoupper($method),
        $data,
        [],
        $files,
        ['HTTP_ACCEPT' => 'text/html']
    );
    $res = $kernel->handle($r);
    $kernel->terminate($r, $res);
    $lastResponse = $res;

    if ($expectedStatus !== null && $res->getStatusCode() !== $expectedStatus) {
        throw new Exception(sprintf(
            'Expected HTTP %d for %s %s %s, got %d',
            $expectedStatus,
            $who ?? 'guest',
            $method,
            $url,
            $res->getStatusCode()
        ));
    }
    check(true, sprintf('%s %s %s -> %d', $who ?? 'guest', $method, $url, $res->getStatusCode()));

    if ($res instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
        return (string) file_get_contents($res->getFile()->getPathname());
    }
    if ($res instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
        ob_start();
        $res->sendContent();

        return (string) ob_get_clean();
    }

    return (string) $res->getContent();
}
