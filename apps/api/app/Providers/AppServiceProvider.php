<?php

namespace App\Providers;

use App\Services\Ai\AiManager;
use App\Services\Ai\Support\UsageGuard;
use App\Services\Ai\Tools\AiToolRegistry;
use App\Services\Ai\Tools\GetEventSummaryTool;
use App\Services\Ai\Tools\GetSeatingOverviewTool;
use App\Services\Ai\Tools\Assistant;
use App\Services\Assistant\AssistantTurn;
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
            ->register(new GetSeatingOverviewTool())
            // Event assistant (features.event_assistant): read tools + confirmation-gated write tools
            ->register(new Assistant\LookupGuestTool())
            ->register(new Assistant\SearchVendorsTool())
            ->register(new Assistant\GetBudgetBreakdownTool())
            ->register(new Assistant\ListOverdueTasksTool())
            ->register(new Assistant\AddGuestTool())
            ->register(new Assistant\AddTaskTool())
            ->register(new Assistant\AddBudgetItemTool())
            ->register(new Assistant\DraftGuestMessageTool())
            ->register(new Assistant\SaveVendorTool())
            ->register(new Assistant\OpenSeatingAutoTablesTool()));
        $this->app->scoped(AssistantTurn::class);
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
