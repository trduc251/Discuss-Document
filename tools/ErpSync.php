<?php

/** One-way deployment from this working tree to a separate, local ERP.Core. */
final class ErpSync
{
    private const ORIGINAL_ROUTES = [
        'Discuss/Routes/web.php' => 'cda02c9725042511a3a1f7bf20c1278f88d26e5836e23a52c8309af7125b2177',
        'Documents/Routes/web.php' => 'c7d897b787724a94bc5da4922666b1de5f63a52eda58be25da3e43b1a87808bf',
    ];

    private readonly string $repo;
    private readonly string $core;

    public function __construct(string $root)
    {
        $this->repo = dirname(__DIR__);
        $core = realpath($root);
        if (! $core || $core === $this->repo || ! is_file("$core/artisan") || ! is_file("$core/app/Training/Routes.php")) {
            throw new RuntimeException('Cần thư mục ERP.Core riêng chứa artisan và app/Training/Routes.php.');
        }
        $this->core = $core;
    }

    private function gitStatus(): void
    {
        $command = ['git', '--no-optional-locks', 'status', '--porcelain=v2', '--branch', '--', 'Modules/Discuss', 'Modules/Documents'];
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes, $this->repo);
        if (! is_resource($process)) {
            throw new RuntimeException('Không chạy được Git.');
        }
        $status = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($process) !== 0 || ! preg_match('/^# branch\.oid ([a-f0-9]{7})/m', $status, $commit)
            || ! preg_match('/^# branch\.head (.+)$/m', $status, $branch)) {
            throw new RuntimeException('Không xác định được nhánh và commit của repo Git.');
        }
        $dirty = preg_match('/^[12u?] /m', $status) ? ' + thay đổi chưa commit' : '';
        echo "[Git] $this->repo | $branch[1] @ $commit[1]$dirty\n[ERP] $this->core\n";
        if (preg_match('/^u /m', $status)) {
            throw new RuntimeException('Hãy giải quyết xung đột Git trong hai module trước khi đồng bộ.');
        }
    }

    public function sources(): array
    {
        clearstatcache(true);
        if (! file_exists("$this->repo/.git")) {
            throw new RuntimeException('Thiếu .git. Hãy dùng repo Git, tránh chạy từ bản ZIP.');
        }
        $hashes = [];
        foreach (['Discuss', 'Documents'] as $module) {
            $dir = "$this->repo/Modules/$module";
            if (! is_dir($dir) || is_link($dir) || is_link(dirname($dir))) {
                throw new RuntimeException("Thiếu hoặc sai thư mục nguồn $dir.");
            }
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->isLink() || ! $file->isFile() || ! in_array($file->getExtension(), ['php', 'md', 'json', 'css', 'js'], true)) {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
                if (preg_match('~^(Config|Database|Enums|Contracts|Models|Providers|Policies|Events|Listeners|Http|Resources|Routes|Services|Jobs|Examples|Tests)/|^(REQUIREMENTS|CUSTOMIZATION)\.md$~D', $relative)) {
                    $hashes["$module/$relative"] = self::digest($file->getPathname());
                }
            }
        }
        ksort($hashes);
        return $hashes;
    }

    private static function digest(string $file): string
    {
        $hash = hash_file('sha256', $file);
        if ($hash === false) {
            throw new RuntimeException("Không đọc được $file.");
        }
        return $hash;
    }

    public function run(bool $apply, ?array $expected = null): array
    {
        $this->gitStatus();
        $storage = "$this->core/storage/app";
        if (is_link(dirname($storage)) || is_link($storage) || is_link("$storage/dd-sync.json") || is_link("$storage/dd-sync.lock")) {
            throw new RuntimeException('Đường dẫn lưu trạng thái ERP.Core có liên kết.');
        }
        if (! $apply) {
            return $this->sync("$storage/dd-sync.json", false, null);
        }
        self::ensureDirectory($storage);
        $lock = fopen("$storage/dd-sync.lock", 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Không khoá được phiên đồng bộ. Kiểm tra xem có phiên khác đang chạy.');
        }
        try {
            return $this->sync("$storage/dd-sync.json", true, $expected);
        } finally {
            fclose($lock);
        }
    }

    private function sync(string $manifest, bool $apply, ?array $expected): array
    {
        $hashes = $this->sources();
        if ($expected !== null && $hashes !== $expected) {
            throw new RuntimeException('Mã nguồn đang thay đổi, đợi lần kiểm tra tiếp theo.');
        }
        $known = is_file($manifest) ? json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR) : [];
        if (! is_array($known)) {
            throw new RuntimeException("Trạng thái không hợp lệ ở $manifest.");
        }
        $changes = $conflicts = [];
        foreach ($hashes as $key => $hash) {
            $dest = "$this->core/Modules/$key";
            for ($path = $dest; $path !== $this->core; $path = dirname($path)) {
                if (is_link($path) || ($path !== $dest && file_exists($path) && ! is_dir($path))) {
                    throw new RuntimeException("Đường dẫn đích không hợp lệ: $path");
                }
            }
            $old = file_exists($dest) ? self::digest($dest) : null;
            if ($old === $hash) {
                continue;
            }
            if ($old !== null && $old !== ($known[$key] ?? self::ORIGINAL_ROUTES[$key] ?? null)) {
                $conflicts[] = $key;
                continue;
            }
            $changes[$key] = $old;
            echo ($old === null ? "[+] " : "[~] ")."$key\n";
        }
        foreach (array_diff_key($known, $hashes) as $key => $hash) {
            echo "[!] Không còn ở nguồn, không tự xoá ở ERP.Core: $key\n";
        }
        echo count($hashes).' tệp nguồn, '.count($changes).' cần cập nhật, '.count($conflicts)." xung đột.\n";
        if ($conflicts) {
            throw new RuntimeException("Có sửa đổi riêng ở ERP.Core, chưa ghi tệp nào:\n".implode("\n", $conflicts));
        }
        if (! $apply) {
            echo "Chỉ kiểm tra, chưa ghi. Dùng --apply để đồng bộ.\n";
            return $changes;
        }

        foreach ($changes as $key => $old) {
            $source = "$this->repo/Modules/$key";
            $dest = "$this->core/Modules/$key";
            $data = file_get_contents($source);
            if ($data === false || hash('sha256', $data) !== $hashes[$key]) {
                throw new RuntimeException("Nguồn thay đổi khi đang đồng bộ: $key");
            }
            self::ensureDirectory(dirname($dest));
            clearstatcache(true);
            if (is_link($dest) || (file_exists($dest) ? self::digest($dest) : null) !== $old) {
                throw new RuntimeException("Đích thay đổi khi đang đồng bộ: $key");
            }
            self::writeFile($dest, $data);
        }
        $next = $hashes + $known;
        if ($next != $known) {
            self::writeFile($manifest, json_encode($next, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }
        echo "Đã đồng bộ Discuss và Documents.\n";
        return $changes;
    }

    private static function ensureDirectory(string $dir): void
    {
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("Không tạo được $dir.");
        }
    }

    // Stage beside the destination so readers never see a half-written PHP file.
    private static function writeFile(string $path, string $data): void
    {
        $temp = $path.'.'.bin2hex(random_bytes(8)).'.tmp';
        try {
            if (file_put_contents($temp, $data) !== strlen($data) || ! rename($temp, $path)) {
                throw new RuntimeException("Không ghi được $path.");
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}
