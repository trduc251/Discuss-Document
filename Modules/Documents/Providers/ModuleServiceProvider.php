<?php

namespace Modules\Documents\Providers;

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
    }
}
