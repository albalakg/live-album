<?php

namespace App\Services\Ai\Tools\Assistant;

use App\Models\EventTask;
use App\Services\Assistant\AssistantTurn;
use App\Services\Ai\Tools\AiToolContext;
use App\Services\Ai\Tools\EventTool;
use Carbon\Carbon;

class ListOverdueTasksTool extends EventTool
{
    public function name(): string
    {
        return 'list_overdue_tasks';
    }

    public function description(): string
    {
        return 'Open tasks of the current event whose due date has passed (up to 10, oldest first), plus the number due in the next 7 days.';
    }

    public function parameters(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function handle(AiToolContext $ctx, array $args): array
    {
        app(AssistantTurn::class)->source('משימות');
        $today = Carbon::today()->toDateString();
        $open = EventTask::where('event_id', $ctx->event->id)->where('status', '!=', EventTask::STATUS_DONE);

        return [
            'overdue' => (clone $open)->whereNotNull('due_date')->where('due_date', '<', $today)->orderBy('due_date')->limit(10)
                ->get(['title', 'due_date', 'category'])
                ->map(fn ($t) => ['title' => $t->title, 'due' => Carbon::parse($t->due_date)->toDateString(), 'category' => $t->category])->all(),
            'due_next_7_days' => (clone $open)->whereBetween('due_date', [$today, Carbon::today()->addDays(7)->toDateString()])->count(),
        ];
    }
}
