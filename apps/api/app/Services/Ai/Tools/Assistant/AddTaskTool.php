<?php

namespace App\Services\Ai\Tools\Assistant;

use App\Models\EventTask;
use App\Services\Ai\Tools\AiToolContext;
use App\Services\Tasks\EventTaskService;
use App\Services\Tasks\TaskAiService;

class AddTaskTool extends AssistantWriteTool
{
    public function name(): string
    {
        return 'add_task';
    }

    public function description(): string
    {
        return 'Propose adding a task to the event checklist. due_date is YYYY-MM-DD (optional). The host confirms on a card.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'title'    => ['type' => 'string', 'minLength' => 2, 'maxLength' => 120],
                'due_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                'category' => ['type' => 'string', 'enum' => TaskAiService::CATEGORIES],
            ],
            'required' => ['title'],
            'additionalProperties' => false,
        ];
    }

    public function editable(): array
    {
        return ['title', 'due_date', 'category'];
    }

    public function handle(AiToolContext $ctx, array $args): array
    {
        $task = (new EventTaskService())->create((int) $ctx->event->id, (int) $ctx->user->id, [
            'title'           => $args['title'],
            'category'        => $args['category'] ?? 'plan',
            'pinned_due_date' => $args['due_date'] ?? null,
            'priority'        => 'medium',
            'source'          => EventTask::SOURCE_AI,
            'ai_reason'       => 'נוסף על ידי ליאור, מפיקת האירוע',
        ]);

        return ['resource' => 'tasks', 'task' => ['id' => $task['id'] ?? null, 'title' => $task['title'] ?? $args['title'], 'due_date' => $task['due_date'] ?? null]];
    }
}
