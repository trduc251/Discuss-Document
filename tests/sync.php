<?php

// Test the real working tree against an empty, disposable ERP.Core. No database required.
if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__).'/tools/ErpSync.php';

function verify(bool $ok, string $description): void
{
    if (! $ok) {
        throw new RuntimeException("FAIL $description");
    }
    echo "OK $description\n";
}

function expectFailure(callable $action, string $message): void
{
    try {
        $action();
    } catch (RuntimeException $error) {
        verify(str_contains($error->getMessage(), $message), $message);
        return;
    }
    throw new RuntimeException("Thiếu lỗi: $message");
}

$root = sys_get_temp_dir().'/dd-sync-'.bin2hex(random_bytes(8));
if (! mkdir($root)) {
    throw new RuntimeException('Không tạo được thư mục kiểm thử.');
}
try {
    mkdir("$root/app/Training", 0755, true);
    touch("$root/artisan");
    touch("$root/app/Training/Routes.php");
    $sync = new ErpSync($root);
    $sources = $sync->sources();
    $a = 'Discuss/Routes/web.php';
    $b = 'Documents/Routes/web.php';
    $manifest = "$root/storage/app/dd-sync.json";
    verify(isset($sources[$a], $sources[$b]), 'both modules present');
    $plan = $sync->run(false);
    verify(count($plan) === count($sources) && ! file_exists("$root/storage") && ! file_exists("$root/Modules"), 'dry run has no writes');

    $sync->run(true);
    $known = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
    verify($known === $sources, 'manifest matches source');
    foreach ($known as $key => $hash) {
        if (hash_file('sha256', "$root/Modules/$key") !== $hash) {
            throw new RuntimeException("Sai tệp $key");
        }
    }
    verify($sync->run(true) === [], 'second run does not copy files');

    // Simulate a previous deployment and an independent edit in the other module.
    file_put_contents("$root/Modules/$a", 'old');
    $known[$a] = hash('sha256', 'old');
    $known['Discuss/Models/Retired.php'] = hash('sha256', 'keep');
    file_put_contents("$root/Modules/Discuss/Models/Retired.php", 'keep');
    file_put_contents($manifest, json_encode($known));
    file_put_contents("$root/Modules/$b", 'local');
    expectFailure(fn () => $sync->run(true), $b);
    verify(file_get_contents("$root/Modules/$a") === 'old' && file_get_contents("$root/Modules/$b") === 'local', 'conflict blocks all writes');

    copy(dirname(__DIR__)."/Modules/$b", "$root/Modules/$b");
    expectFailure(fn () => $sync->run(true, []), 'Mã nguồn đang thay đổi');
    verify(array_keys($sync->run(true)) === [$a] && hash_file('sha256', "$root/Modules/$a") === $sources[$a], 'only outdated file replaced');
    verify(file_get_contents("$root/Modules/Discuss/Models/Retired.php") === 'keep', 'removed source does not delete destination');

    $lock = fopen("$root/storage/app/dd-sync.lock", 'c');
    try {
        verify(flock($lock, LOCK_EX | LOCK_NB), 'exclusive lock');
        expectFailure(fn () => $sync->run(true), 'phiên đồng bộ');
    } finally {
        fclose($lock);
    }
    echo "PASS sync\n";
} finally {
    $tree = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($tree, RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($root);
}
