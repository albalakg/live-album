<?php

namespace App\Services\Ai\Tools\Assistant;

use App\Services\Assistant\AssistantTurn;
use App\Services\Assistant\EventSnapshot;
use App\Services\Ai\Tools\AiToolContext;
use App\Services\Ai\Tools\EventTool;

class GetBudgetBreakdownTool extends EventTool
{
    public function name(): string
    {
        return 'get_budget_breakdown';
    }

    public function description(): string
    {
        return 'Budget of the current event in ILS: total, planned, committed, paid, unallocated, overruns and expected cost per category.';
    }

    public function parameters(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function handle(AiToolContext $ctx, array $args): array
    {
        app(AssistantTurn::class)->source('תקציב');

        return (new EventSnapshot())->build($ctx->event)['budget'];
    }
}
