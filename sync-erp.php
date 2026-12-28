<?php

// Run from CLI. Only deploy the two modules to a separate local ERP.Core checkout.
if (PHP_SAPI !== 'cli') {
    exit;
}
$root = isset($argv[1]) ? realpath($argv[1]) : false;
if (! $root || ! is_file("$root/app/Training/Routes.php") || ! is_file("$root/artisan")) {
    throw new RuntimeException('Thiếu bản ERP.Core riêng. Hãy truyền đường dẫn tới thư mục chứa artisan.');
}
$manifest = "$root/storage/app/dd-sync.json";
$known = is_file($manifest) ? json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR) : [];
$plan = [];
foreach (['Discuss', 'Documents'] as $name) {
    foreach (["Modules/$name"] as $layer) {
        $dir = __DIR__.'/'.$layer;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! $file->isFile() || $file->isLink() || ! in_array($file->getExtension(), ['php', 'md', 'json', 'css', 'js'], true)) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
            if (! preg_match('~^(Config|Database|Enums|Contracts|Models|Providers|Http|Resources|Routes|Services|Jobs|Examples|Tests)/|^(REQUIREMENTS|CUSTOMIZATION)\.md$~D', $relative)) {
                continue;
            }
            $key = "$name/$relative";
            $plan[$key] = $file->getPathname();
        }
    }
}
foreach ($plan as $key => $source) {
    $dest = "$root/Modules/$key";
    if (! file_exists($dest)) {
        continue;
    }
    $old = hash_file('sha256', $dest);
    if ($old === hash_file('sha256', $source)) {
        continue;
    }
    if (isset($known[$key]) && $old === $known[$key]) {
        continue;
    }
    $original = [
        'Discuss/Routes/web.php' => 'cda02c9725042511a3a1f7bf20c1278f88d26e5836e23a52c8309af7125b2177',
        'Documents/Routes/web.php' => 'c7d897b787724a94bc5da4922666b1de5f63a52eda58be25da3e43b1a87808bf',
    ];
    if (($original[$key] ?? null) === $old) {
        continue;
    }
    throw new RuntimeException("Có sửa đổi riêng ở $dest. Hãy đối chiếu trước khi đồng bộ.");
}
if (($argv[2] ?? '') !== '--apply') {
    echo count($plan)." tệp đã kiểm tra, chưa ghi. Dùng --apply để đồng bộ.\n";
    exit;
}
foreach ($plan as $key => $source) {
    $dest = "$root/Modules/$key";
    if (! is_dir(dirname($dest))) {
        mkdir(dirname($dest), 0755, true);
    }
    $known[$key] = hash_file('sha256', $source);
    if (is_file($dest) && hash_file('sha256', $dest) === $known[$key]) {
        continue;
    }
    if (! copy($source, $dest)) {
        throw new RuntimeException("Không thể ghi $dest");
    }
}
if (! is_dir(dirname($manifest))) {
    mkdir(dirname($manifest), 0755, true);
}
if (file_put_contents($manifest, json_encode($known, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) { throw new RuntimeException("Không ghi được manifest"); }
echo "Đã đồng bộ Discuss và Documents vào $root\n";
