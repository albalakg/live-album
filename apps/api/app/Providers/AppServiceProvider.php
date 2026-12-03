<?php

namespace App\Providers;

use App\Services\Ai\AiManager;
use App\Services\Ai\Support\UsageGuard;
use App\Services\Ai\Tools\AiToolRegistry;
use App\Services\Ai\Tools\GetEventSummaryTool;
use App\Services\Ai\Tools\GetSeatingOverviewTool;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // AI layer (config/ai.php, docs/ai.md). Tools are registered here, then allowlisted per feature in config.
        $this->app->singleton(AiToolRegistry::class, fn () => (new AiToolRegistry())
            ->register(new GetEventSummaryTool())
            ->register(new GetSeatingOverviewTool()));
        $this->app->singleton(AiManager::class, fn ($app) => new AiManager($app->make(AiToolRegistry::class)));
        $this->app->singleton(UsageGuard::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
