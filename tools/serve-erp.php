<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__.'/ErpSync.php';

if ($argc < 2 || $argc > 3 || ($argc === 3 && $argv[2] !== '--migrate')) {
    fwrite(STDERR, "Cách dùng: php tools/serve-erp.php <ERP.Core> [--migrate]\n");
    exit(2);
}

// Direct child processes share this console. No shell or intermediate server to leave behind.
function startLocalProcess(string $cwd, string ...$args)
{
    $process = proc_open([PHP_BINARY, ...$args], [STDIN, STDOUT, STDERR], $pipes, $cwd);
    if (! is_resource($process)) {
        throw new RuntimeException('Không thể khởi động PHP.');
    }
    return $process;
}

function runArtisan(string $core, string ...$args): void
{
    if (proc_close(startLocalProcess($core, 'artisan', ...$args)) !== 0) {
        throw new RuntimeException("Lệnh artisan $args[0] bị lỗi.");
    }
}

try {
    $sync = new ErpSync($argv[1]);
    $core = realpath($argv[1]);
    if (! is_file("$core/vendor/autoload.php")) {
        throw new RuntimeException('Cần cài dependency của ERP.Core trước khi chạy.');
    }
    $applied = $sync->sources();
    $sync->run(true, $applied);
    if (($argv[2] ?? null) === '--migrate') {
        runArtisan($core, 'migrate', '--no-interaction');
        runArtisan($core, 'permission:cache-reset');
    }
} catch (Throwable $error) {
    fwrite(STDERR, '[LỖI] '.$error->getMessage()."\n");
    exit(1);
}

$http = $worker = null;
register_shutdown_function(static function () use (&$worker, &$http) {
    foreach ([$worker, $http] as $process) {
        if (is_resource($process)) {
            if (proc_get_status($process)['running']) {
                proc_terminate($process);
            }
            proc_close($process);
        }
    }
});
$workerArgs = ['artisan', 'queue:work', '--queue=documents,examples,default', '--sleep=1', '--tries=2', '--timeout=60'];
$http = startLocalProcess($core.'/public', '-S', '127.0.0.1:8080', $core.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
$worker = startLocalProcess($core, ...$workerArgs);
echo "http://127.0.0.1:8080 | Tự đồng bộ khi lưu Modules/Discuss và Modules/Documents. Ctrl+C để dừng.\n";

$pending = null;
$restart = false;
$lastError = null;
$nextScan = microtime(true);
while (($httpState = proc_get_status($http))['running']) {
    usleep(250000);
    $status = proc_get_status($worker);
    if (! $status['running']) {
        proc_close($worker);
        if (! $restart || $status['exitcode'] !== 0) {
            fwrite(STDERR, "[ERP] Worker đã dừng.\n");
            exit(1);
        }
        $worker = startLocalProcess($core, ...$workerArgs);
        $restart = false;
        echo "[ERP] Worker đã nạp mã mới.\n";
    }
    if (microtime(true) < $nextScan) {
        continue;
    }
    $nextScan = microtime(true) + 1;
    try {
        $current = $sync->sources();
        if ($current === $applied) {
            $pending = $lastError = null;
            continue;
        }
        // Wait for two identical scans to avoid copying a save or checkout in progress.
        if ($current !== $pending) {
            $pending = $current;
            continue;
        }
        $sync->run(true, $current);
        $needsRestart = false;
        foreach (array_keys(array_diff_assoc($current, $applied)) as $file) {
            if (str_contains($file, '/Database/Migrations/')) {
                echo "[ERP] Migration mới hoặc đã sửa. Kiểm tra trước khi chạy lại với --migrate.\n";
            }
            if (str_ends_with($file, '.php') && ! str_ends_with($file, '.blade.php')) {
                $needsRestart = true;
            }
        }
        if ($needsRestart && ! $restart) {
            // Allow the worker to finish its current job before it exits.
            runArtisan($core, 'queue:restart');
            $restart = true;
        }
        $applied = $current;
        $pending = $lastError = null;
        echo "[ERP] Tải lại trang để xem thay đổi.\n";
    } catch (Throwable $error) {
        if ($lastError !== $error->getMessage()) {
            $lastError = $error->getMessage();
            fwrite(STDERR, "[LỖI] $lastError\n");
        }
        $nextScan = microtime(true) + 5;
    }
}
exit($httpState['exitcode']);
