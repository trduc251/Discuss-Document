<?php

namespace Modules\Documents\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Modules\Documents\Models\DocumentVersion;

final class RenderText implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(public int $versionId) {}

    public function handle(): void
    {
        $version = DocumentVersion::find($this->versionId);
        if (! $version || $version->render_status->value === 'ready') {
            return;
        }
        $disk = Storage::disk('local');
        $raw = $disk->get($version->storage_path);
        if (! is_string($raw) || hash('sha256', $raw) !== $version->sha256) {
            throw new \RuntimeException('Sai checksum hoặc thiếu dữ liệu.');
        }
        if (! mb_check_encoding($raw, 'UTF-8') || str_contains($raw, "\0")) {
            $version->forceFill(['render_status' => 'failed', 'render_error' => 'Cần văn bản UTF-8.'])->save();

            return;
        }
        $path = 'documents/preview/'.$version->sha256.'.md';
        if (! $disk->put($path, str_replace(["\r\n", "\r"], "\n", $raw))) {
            throw new \RuntimeException('Không lưu được bản xem.');
        }
        $version->forceFill(['render_status' => 'ready', 'parser_version' => 'text-utf8-v1', 'markdown_path' => $path, 'render_error' => null])->save();
    }

    public function failed(?\Throwable $e): void
    {
        DocumentVersion::whereKey($this->versionId)->where('render_status', 'pending')
            ->update(['render_status' => 'failed', 'render_error' => 'Không thể đọc tệp nguồn.']);
    }
}
