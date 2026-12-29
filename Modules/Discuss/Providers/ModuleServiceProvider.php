<?php

namespace Modules\Discuss\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Discuss\Services\ChannelAccessService;

final class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ChannelAccessService::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'discuss');
    }
}
