<?php

namespace Modules\Documents\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Modules\Documents\Contracts\DocumentAccessContract;
use Modules\Documents\Services\DocumentAccessService;

final class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/config.php', 'documents');
        $this->app->singleton(DocumentAccessService::class);
        $this->app->singleton(DocumentAccessContract::class, fn ($app) => $app->make(DocumentAccessService::class));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'documents');

        $registerLimiter = static function (string $name, string $configKey, int $default, string $message): void {
            RateLimiter::for($name, static function (Request $request) use ($name, $configKey, $default, $message) {
                $perMin = max(1, (int) config($configKey, $default));
                $key = $name.':'.($request->user()?->id ?? $request->ip());

                return Limit::perMinute($perMin)
                    ->by($key)
                    ->response(static function (Request $req, array $headers) use ($message) {
                        if ($req->expectsJson()) {
                            return response()->json(['message' => $message], 429, $headers);
                        }

                        $retry = $headers['Retry-After'] ?? 60;
                        $html = '<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>429 · Giới hạn tần suất</title>'
                            .'<style>body{font:15px/1.6 "Segoe UI",sans-serif;background:#f4f7fb;color:#17263b;display:grid;place-items:center;min-height:100vh;margin:0;padding:16px}'
                            .'.box{max-width:480px;background:#fff;border:1px solid #dce3ed;border-radius:14px;padding:28px;box-shadow:0 6px 20px rgba(15,23,42,.06)}h1{margin:0 0 8px;font-size:20px;color:#087468}p{margin:0 0 12px}a{color:#087468;font-weight:600;text-decoration:none}</style></head>'
                            .'<body><div class="box"><h1>429 · Quá nhiều yêu cầu</h1><p>'.e($message).'</p><p><small>Vui lòng thử lại sau khoảng '.(int) $retry.' giây.</small></p><a href="/modules/documents">← Quay lại Documents</a></div></body></html>';

                        return response($html, 429, $headers + ['Content-Type' => 'text/html; charset=UTF-8']);
                    });
            });
        };

        $registerLimiter('documents-upload', 'documents.documents.rate_limits.upload_per_minute', 30, 'Quá nhiều yêu cầu tải lên tài liệu. Vui lòng thử lại sau ít phút.');
        $registerLimiter('documents-download', 'documents.documents.rate_limits.download_per_minute', 60, 'Quá nhiều yêu cầu tải xuống tài liệu. Vui lòng thử lại sau ít phút.');
        $registerLimiter('documents-ai', 'documents.documents.rate_limits.ai_per_minute', 15, 'Quá nhiều yêu cầu phân tích AI nội bộ. Vui lòng thử lại sau ít phút.');
        $registerLimiter('documents-share', 'documents.documents.rate_limits.share_per_minute', 30, 'Quá nhiều yêu cầu liên kết chia sẻ hoặc phân quyền. Vui lòng thử lại sau ít phút.');
        $registerLimiter('documents-mutate', 'documents.documents.rate_limits.mutate_per_minute', 60, 'Quá nhiều thao tác thay đổi tài liệu. Vui lòng thử lại sau ít phút.');
    }
}
