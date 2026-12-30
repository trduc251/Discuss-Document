<?php

namespace Modules\Discuss\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Modules\Discuss\Contracts\DiscussNotificationGateway;
use Modules\Discuss\Contracts\DiscussUnitResolver;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\Message;
use Modules\Discuss\Models\MessageAttachment;
use Modules\Discuss\Policies\AttachmentPolicy;
use Modules\Discuss\Policies\ChannelPolicy;
use Modules\Discuss\Policies\MessagePolicy;
use Modules\Discuss\Services\AuditLogger;
use Modules\Discuss\Services\ChannelAccessService;
use Modules\Discuss\Services\DefaultUnitResolver;
use Modules\Discuss\Services\NotificationService;

final class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/discuss.php', 'discuss');

        $this->app->singleton(DiscussUnitResolver::class, DefaultUnitResolver::class);
        $this->app->singleton(AuditLogger::class);
        $this->app->singleton(ChannelAccessService::class);
        $this->app->singleton(NotificationService::class);
        $this->app->singleton(DiscussNotificationGateway::class, NotificationService::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'discuss');

        Gate::policy(Channel::class, ChannelPolicy::class);
        Gate::policy(Message::class, MessagePolicy::class);
        Gate::policy(MessageAttachment::class, AttachmentPolicy::class);

        RateLimiter::for('discuss-send', function (Request $request) {
            $perMin = max(1, (int) config('discuss.rate_limits.send_per_minute', 60));
            $key = 'dsc-send:'.($request->user()?->id ?? $request->ip());

            return Limit::perMinute($perMin)->by($key);
        });

        RateLimiter::for('discuss-upload', function (Request $request) {
            $perMin = max(1, (int) config('discuss.rate_limits.upload_per_minute', 20));
            $key = 'dsc-upload:'.($request->user()?->id ?? $request->ip());

            return Limit::perMinute($perMin)->by($key);
        });

        RateLimiter::for('discuss-search', function (Request $request) {
            $perMin = max(1, (int) config('discuss.rate_limits.search_per_minute', 60));
            $key = 'dsc-search:'.($request->user()?->id ?? $request->ip());

            return Limit::perMinute($perMin)->by($key);
        });

        // Register Broadcast channel auth callbacks safely even if Reverb is not installed.
        $channelsFile = __DIR__.'/../Routes/channels.php';
        if (is_file($channelsFile) && config('discuss.realtime.driver') === 'reverb') {
            require $channelsFile;
        }
    }
}
