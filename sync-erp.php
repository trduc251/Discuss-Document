<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__.'/tools/ErpSync.php';

$mode = $argv[2] ?? '--check';
if ($argc < 2 || $argc > 3 || ! in_array($mode, ['--check', '--apply'], true)) {
    fwrite(STDERR, "Cách dùng: php sync-erp.php <ERP.Core> [--check | --apply]\n");
    exit(2);
}

try {
    (new ErpSync($argv[1]))->run($mode === '--apply');
} catch (Throwable $error) {
    fwrite(STDERR, '[LỖI] '.$error->getMessage()."\n");
    exit(1);
}
