<?php

namespace Modules\Documents\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Modules\Documents\Enums\VersionRenderStatus;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Services\DocxTextExtractor;

final class RenderText implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(public int $versionId) {}

    public function handle(): void
    {
        $version = DocumentVersion::find($this->versionId);
        if (! $version || $version->render_status === VersionRenderStatus::Ready) {
            return;
        }

        $claimed = DocumentVersion::whereKey($this->versionId)
            ->where('render_status', '!=', VersionRenderStatus::Ready->value)
            ->update(['render_status' => VersionRenderStatus::Processing->value]);

        if ($claimed === 0) {
            return;
        }

        $disk = Storage::disk('local');
        $raw = $disk->get($version->storage_path);
        if (! is_string($raw) || hash('sha256', $raw) !== $version->sha256) {
            throw new \RuntimeException('Sai checksum hoặc thiếu dữ liệu.');
        }

        $isDocx = $this->isDocxVersion($version);
        $parserVersion = $isDocx ? 'docx-php-v1' : 'text-utf8-v1';

        if ($isDocx) {
            $tmp = tempnam(sys_get_temp_dir(), 'dd_docx_');
            if ($tmp === false) {
                throw new \RuntimeException('Không tạo được tệp tạm để đọc DOCX.');
            }
            try {
                file_put_contents($tmp, $raw);
                $text = (new DocxTextExtractor)->extractText($tmp);
            } catch (\RuntimeException $e) {
                DocumentVersion::whereKey($this->versionId)
                    ->where('render_status', '!=', VersionRenderStatus::Ready->value)
                    ->update([
                        'render_status' => VersionRenderStatus::Failed->value,
                        'parser_version' => $parserVersion,
                        'markdown_path' => null,
                        'render_error' => $e->getMessage(),
                    ]);

                return;
            } finally {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        } else {
            $text = $raw;
        }

        if (! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            DocumentVersion::whereKey($this->versionId)
                ->where('render_status', '!=', VersionRenderStatus::Ready->value)
                ->update([
                    'render_status' => VersionRenderStatus::Failed->value,
                    'render_error' => 'Cần văn bản UTF-8.',
                ]);

            return;
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $text);
        $warning = $this->detectWarning($normalized);
        if ($warning !== null) {
            DocumentVersion::whereKey($this->versionId)
                ->where('render_status', '!=', VersionRenderStatus::Ready->value)
                ->update([
                    'render_status' => VersionRenderStatus::Warning->value,
                    'parser_version' => $parserVersion,
                    'markdown_path' => null,
                    'render_error' => $warning,
                ]);

            return;
        }

        $path = 'documents/preview/'.$version->sha256.'.md';
        if (! $disk->put($path, $normalized)) {
            throw new \RuntimeException('Không lưu được bản xem.');
        }

        DocumentVersion::whereKey($this->versionId)
            ->where('render_status', '!=', VersionRenderStatus::Ready->value)
            ->update([
                'render_status' => VersionRenderStatus::Ready->value,
                'parser_version' => $parserVersion,
                'markdown_path' => $path,
                'render_error' => null,
            ]);
    }

    private function isDocxVersion(DocumentVersion $version): bool
    {
        $ext = strtolower((string) pathinfo((string) $version->original_filename, PATHINFO_EXTENSION));

        return $ext === 'docx'
            || strtolower((string) $version->mime_type) === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    }

    public function failed(?\Throwable $e): void
    {
        DocumentVersion::whereKey($this->versionId)
            ->whereIn('render_status', [VersionRenderStatus::Pending->value, VersionRenderStatus::Processing->value])
            ->update([
                'render_status' => VersionRenderStatus::Failed->value,
                'render_error' => 'Không thể đọc tệp nguồn.',
            ]);
    }

    private function detectWarning(string $text): ?string
    {
        if (preg_match('/[\p{L}\p{N}\p{P}\p{S}]/u', $text) !== 1) {
            return 'Không tìm thấy ký tự in được ngoài khoảng trắng, cần đối chiếu/OCR bản gốc.';
        }

        if (str_contains($text, "\u{FFFD}")) {
            return 'Nội dung chứa ký tự thay thế (U+FFFD), cần đối chiếu/OCR bản gốc.';
        }

        if (preg_match('/[\x01-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text) === 1) {
            return 'Nội dung chứa ký tự điều khiển bất thường, cần đối chiếu/OCR bản gốc.';
        }

        return null;
    }
}
