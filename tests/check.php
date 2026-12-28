<?php

// php tests/check.php <ERP root>. A new in-memory DB for every run, no demo credentials.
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
$_ENV['CACHE_PREFIX'] = $_SERVER['CACHE_PREFIX'] = 'dd_test_';
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://127.0.0.1:8080/'));
$kernel->bootstrap();
config(['database.default' => 'dd_test', 'database.connections.dd_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
    'queue.default' => 'sync', 'cache.default' => 'array', 'session.driver' => 'array', 'app.debug' => false, 'hashing.bcrypt.rounds' => 4]);
if (DB::connection()->getDatabaseName() !== ':memory:' || ! $app->environment('testing')) {
    throw new LogicException('Unsafe test DB');
}
$dir = storage_path('framework/testing/dd-'.Str::random(10));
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
foreach (['a', 'b', 'c'] as $id) {
    $u = User::create(['email' => "$id@example.test", 'name' => "User $id", 'password' => Str::random(32)]);
    if ($id === 'a') {
        $u->givePermissionTo(['access Discuss', 'access Documents']);
    }
    if ($id === 'b') {
        $role = Role::create(['name' => 'demo.dd', 'guard_name' => 'web']);
        $role->syncPermissions(['access Discuss', 'access Documents']);
        $u->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
    $users[$id] = $u;
}
$n = 0;
function check($ok, $label)
{
    global $n;
    if (! $ok) {
        throw new Exception("FAIL $label");
    }
    echo ++$n." OK $label\n";
}
function hit($who, $url, $post = null, $code = 200, $files = [])
{
    global $kernel,$users;
    Auth::forgetGuards();
    if ($who) {
        Auth::setUser($users[$who]);
    }
    $r = Request::create('http://127.0.0.1:8080'.$url, $post === null ? 'GET' : 'POST', $post ?? [], [], $files, ['HTTP_ACCEPT' => 'text/html']);
    $res = $kernel->handle($r);
    $kernel->terminate($r, $res);
    $exception = $res->exception ?? null;
    if ($code === 'invalid' && $res->getStatusCode() === 302 && $exception instanceof ValidationException) {
        check(true, 'rejected invalid input');

        return;
    }
    if ($res->getStatusCode() !== $code || ($code === 302 && $who && $exception)) {
        if ($exception instanceof ValidationException) {
            echo json_encode($exception->errors())."\n";
        }
        if ($exception) {
            throw $exception;
        }
        throw new Exception('Unexpected '.$res->getStatusCode()." for $url");
    }
    check(true, "$who $url $code");

    return $res->getContent();
}
function fileData($s)
{
    return UploadedFile::fake()->createWithContent('notes.txt', $s);
}
$d = '/modules/discuss';
$f = '/modules/documents';
hit(null, $d, null, 302);
hit('c', $d, null, 403);
hit('c', $f, null, 403);
hit('a', $d);
hit('a', $d.'/channels', ['name' => 'Kênh riêng'], 302);
$channel = ['channel' => 1];
hit('b', $d.'?channel=1', null, 404);
hit('a', $d.'/members', $channel + ['email' => 'b@example.test'], 302);
hit('b', $d.'?channel=1');
$data = $channel + ['request_id' => (string) Str::uuid(), 'body' => 'Tin bí mật', 'mention' => 2];
hit('a', $d.'/messages', $data, 302, ['attachment' => fileData('chat file')]);
hit('a', $d.'/messages', $data, 302, ['attachment' => fileData('chat file')]);
check(DB::table('dsc_messages')->count() === 1 && DB::table('dsc_notifications')->where('kind', 'mention')->count() === 1, 'idempotent');
hit('b', $d.'/messages', $channel + ['request_id' => (string) Str::uuid(), 'reply' => 1, 'body' => 'Đã nhận'], 302);
check(str_contains(hit('b', $d.'?channel=1&q='.urlencode('Tin bí mật')), 'Tin bí mật'), 'search');
check(str_contains(hit('b', $d.'?channel=1'), 'Đã nhắc đến bạn'), 'mention badge');
hit('b', $d.'/read', $channel, 302);
check(! str_contains(hit('b', $d.'?channel=1'), 'Đã nhắc đến bạn'), 'mark read');
hit('b', $d.'/archive', $channel + ['archived' => 1], 403);
hit('b', $d.'/attachments/1');
$edit = $channel + ['message' => 1, 'revision' => 1, 'body' => 'Sửa'];
hit('b', $d.'/revise', $edit, 404);
hit('a', $d.'/revise', $edit, 302);
hit('a', $d.'/revise', $edit, 409);
hit('a', $d.'/members', $channel + ['remove' => 2], 302);
hit('b', $d.'/attachments/1', null, 404);
hit('b', $d.'?channel=1', null, 404);
hit('a', $d.'/archive', $channel + ['archived' => 1], 302);
hit('a', $d.'/messages', $data, 409);
hit('a', $d.'/archive', $channel + ['archived' => 0], 302);
hit('a', $d.'?channel=1');
hit('a', $f);
hit('a', $f.'/folders', ['name' => 'Gốc'], 302);
hit('a', $f.'/folders', ['name' => 'Con', 'parent' => 1], 302);
check(str_contains(hit('a', $f.'?folder=1'), 'Con'), 'nested folder');
hit('a', $f.'/move', ['folder' => 1, 'target' => 2], 'invalid');
check(DB::table('doc_folders')->find(1)->parent_id === null, 'no cycle');
hit('b', $f.'?folder=1', null, 404);
$upload = ['title' => 'Bản nội bộ', 'folder' => 1, 'request_id' => (string) Str::uuid()];
hit('a', $f.'/upload', $upload, 302, ['file' => fileData("Nội dung\n<script>bad()</script>")]);
$doc = ['document' => 1];
check(! str_contains(hit('a', $f.'?document=1'), '<script>bad()'), 'escape');
hit('b', $f.'?document=1', null, 404);
check(! str_contains(hit('b', $f), 'Bản nội bộ'), 'search ACL');
hit('a', $f.'/access', $doc + ['email' => 'b@example.test'], 302);
hit('b', $f.'?document=1');
hit('b', $f.'/versions/1');
hit('b', $f.'/archive', $doc + ['archived' => 1], 404);
hit('a', $f.'/upload', $doc + ['request_id' => (string) Str::uuid(), 'note' => 'Update'], 302, ['file' => fileData('Second version')]);
check(str_contains(hit('a', $f.'?document=1&version=1'), 'Second version'), 'compare');
hit('a', $f.'/current', $doc + ['version' => 1], 302);
check(DB::table('doc_documents')->find(1)->current_version_id === 1 && DB::table('doc_versions')->count() === 2, 'immutable history');
hit('a', $f.'/move', $doc + ['target' => 2], 302);
hit('a', $f.'/access', $doc + ['revoke' => 2], 302);
hit('b', $f.'/versions/1', null, 404);
check(! str_contains(hit('b', $f.'?q='.urlencode('Bản nội bộ')), '<b>Bản nội bộ</b>'), 'revoke removes search result');
hit('a',$f.'/access',$doc + ['email' => 'b@example.test'],302);
hit('a',$f.'/archive',$doc + ['archived' => 1],302);
hit('b',$f.'/versions/2',null,404);
hit('a',$f.'?scope=archived');
hit('a',$f.'/archive',$doc + ['archived' => 0],302);
hit('b',$f.'?document=1',null,404);
DB::table('system_modules')->where('code','Documents')->update(['enabled' => false]);
hit('a',$f,null,404);
echo "PASS $n\n";
