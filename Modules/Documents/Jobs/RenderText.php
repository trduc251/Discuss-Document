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
        if (! $disk->exists($version->storage_path)) {
            throw new \RuntimeException('Sai checksum hoặc thiếu dữ liệu.');
        }
        $absPath = $disk->path($version->storage_path);
        if (hash_file('sha256', $absPath) !== $version->sha256) {
            throw new \RuntimeException('Sai checksum hoặc thiếu dữ liệu.');
        }
        $ext = strtolower((string) pathinfo((string) $version->original_filename, PATHINFO_EXTENSION));
        $mime = strtolower((string) $version->mime_type);
        $isDocx = $ext === 'docx'
            || $mime === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        $isPdf = $ext === 'pdf' || $mime === 'application/pdf';
        $warnings = [];
        $raw = null;

        if ($isPdf) {
            $parserVersion = 'pdf-flate-v2';
            $raw = $disk->get($version->storage_path);
            $extracted = is_string($raw) ? $this->probePdfText($raw) : null;
            if ($extracted === null || mb_strlen(trim($extracted)) < 30) {
                $ocrText = $this->tryLocalTesseract($absPath);
                if ($ocrText !== null && mb_strlen(trim($ocrText)) >= 20) {
                    $parserVersion = 'tesseract-local-v1';
                    $extracted = $ocrText;
                    $warnings[] = 'ocr_extracted';
                }
            }
            if ($extracted === null || mb_strlen(trim($extracted)) < 30) {
                $warnings[] = 'needs_ocr';
                DocumentVersion::whereKey($this->versionId)
                    ->where('render_status', '!=', VersionRenderStatus::Ready->value)
                    ->update([
                        'render_status' => VersionRenderStatus::Warning->value,
                        'parser_version' => $parserVersion,
                        'markdown_path' => null,
                        'warning_flags_json' => $warnings,
                        'render_error' => 'Chưa có bộ đọc PDF/OCR cục bộ; chỉ lưu bản gốc.',
                    ]);

                return;
            }
            $text = $extracted;
        } elseif ($isDocx) {
            $parserVersion = 'docx-php-v1';
            $raw = $disk->get($version->storage_path);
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
                        'warning_flags_json' => ['docx_parse_warning'],
                        'render_error' => $e->getMessage(),
                    ]);

                return;
            } finally {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        } else {
            $parserVersion = 'text-utf8-v2';
            $text = (string) ($disk->get($version->storage_path) ?? '');
        }

        if (! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            DocumentVersion::whereKey($this->versionId)
                ->where('render_status', '!=', VersionRenderStatus::Ready->value)
                ->update([
                    'render_status' => VersionRenderStatus::Failed->value,
                    'parser_version' => $parserVersion,
                    'warning_flags_json' => ['invalid_utf8'],
                    'render_error' => 'Cần văn bản UTF-8.',
                ]);

            return;
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $text);
        $blockingWarning = $this->detectBlockingWarning($normalized);
        if ($blockingWarning !== null) {
            $warnings[] = $blockingWarning['flag'];
            DocumentVersion::whereKey($this->versionId)
                ->where('render_status', '!=', VersionRenderStatus::Ready->value)
                ->update([
                    'render_status' => VersionRenderStatus::Warning->value,
                    'parser_version' => $parserVersion,
                    'markdown_path' => null,
                    'warning_flags_json' => array_values(array_unique($warnings)),
                    'render_error' => $blockingWarning['message'],
                ]);

            return;
        }

        if (preg_match('/<\s*(script|iframe|object|embed|style|svg)\b|on[a-z]+\s*=|javascript\s*:|data\s*:\s*text\/html/i', $normalized) === 1) {
            $warnings[] = 'sanitized_html';
        }
        if (mb_strlen(trim($normalized)) < 20) {
            $warnings[] = 'short_text';
        }

        $lineCount = count(explode("\n", $normalized));
        $path = 'documents/preview/'.$version->sha256.'.md';
        if (! $disk->put($path, $normalized)) {
            throw new \RuntimeException('Không lưu được bản xem.');
        }

        // Never modify doc_documents.current_version_id so slow older parses cannot overwrite newer versions.
        DocumentVersion::whereKey($this->versionId)
            ->where('render_status', '!=', VersionRenderStatus::Ready->value)
            ->update([
                'render_status' => VersionRenderStatus::Ready->value,
                'parser_version' => $parserVersion,
                'markdown_path' => $path,
                'line_count' => $lineCount,
                'warning_flags_json' => $warnings === [] ? null : array_values(array_unique($warnings)),
                'render_error' => null,
            ]);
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

    /**
     * @return array{flag: string, message: string}|null
     */
    private function detectBlockingWarning(string $text): ?array
    {
        if (preg_match('/[\p{L}\p{N}\p{P}\p{S}]/u', $text) !== 1) {
            return ['flag' => 'empty_text', 'message' => 'Không tìm thấy ký tự in được ngoài khoảng trắng, cần đối chiếu/OCR bản gốc.'];
        }

        if (str_contains($text, "\u{FFFD}")) {
            return ['flag' => 'encoding_symbols', 'message' => 'Nội dung chứa ký tự thay thế (U+FFFD), cần đối chiếu/OCR bản gốc.'];
        }

        if (preg_match('/[\x01-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text) === 1) {
            return ['flag' => 'control_chars', 'message' => 'Nội dung chứa ký tự điều khiển bất thường, cần đối chiếu/OCR bản gốc.'];
        }

        return null;
    }

    private function probePdfText(string $raw): ?string
    {
        $buffers = [$raw];
        // Safely decompress /FlateDecode streams with a strict 2 MB cap per stream (anti-zlib-bomb)
        if (function_exists('gzuncompress') && preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $streams)) {
            $totalDecoded = 0;
            foreach (array_slice($streams[1], 0, 20) as $blob) {
                if ($totalDecoded >= 2097152) {
                    break;
                }
                $inflated = @gzuncompress($blob, 262144);
                if (is_string($inflated) && $inflated !== '') {
                    $totalDecoded += strlen($inflated);
                    $buffers[] = $inflated;
                }
            }
        }

        $chunks = [];
        foreach ($buffers as $buf) {
            if (preg_match_all('/\(([^()]{2,200})\)\s*Tj/s', $buf, $matches)) {
                foreach ($matches[1] as $m) {
                    $cleaned = trim(preg_replace('/\\\\[nrt]/', ' ', $m) ?? $m);
                    if ($cleaned !== '' && mb_check_encoding($cleaned, 'UTF-8')) {
                        $chunks[] = $cleaned;
                    }
                }
            }
            if (preg_match_all('/\[(.*?)\]\s*TJ/s', $buf, $arrays)) {
                foreach ($arrays[1] as $arr) {
                    if (preg_match_all('/\(([^()]{1,120})\)/s', $arr, $parts)) {
                        $joined = trim(implode('', $parts[1]));
                        if ($joined !== '' && mb_check_encoding($joined, 'UTF-8')) {
                            $chunks[] = $joined;
                        }
                    }
                }
            }
        }
        $text = implode("\n", $chunks);

        return mb_strlen($text) >= 30 ? $text : null;
    }

    /**
     * Optional config-gated local Tesseract OCR hook (zero external network).
     */
    private function tryLocalTesseract(string $pdfPath): ?string
    {
        $bin = trim((string) config('documents.documents.ocr_binary', ''));
        if ($bin === '' || ! is_file($bin)) {
            return null;
        }
        $proc = @proc_open([$bin, $pdfPath, 'stdout', '-l', 'vie+eng'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($proc)) {
            return null;
        }
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        return ($code === 0 && mb_check_encoding($out, 'UTF-8')) ? $out : null;
    }
}
