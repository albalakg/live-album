<?php

namespace App\Services\Ai\Tools\Assistant;

use App\Models\EventBudgetCategory;
use App\Services\Ai\Tools\AiToolContext;
use App\Services\Budget\BudgetService;

class AddBudgetItemTool extends AssistantWriteTool
{
    public function name(): string
    {
        return 'add_budget_item';
    }

    public function description(): string
    {
        return 'Propose adding a planned expense line to the budget (amount in ILS). category = an existing budget category name if one fits. The host confirms on a card.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'title'    => ['type' => 'string', 'minLength' => 2, 'maxLength' => 120],
                'amount'   => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000000],
                'category' => ['type' => 'string', 'maxLength' => 60],
            ],
            'required' => ['title', 'amount'],
            'additionalProperties' => false,
        ];
    }

    public function editable(): array
    {
        return ['title', 'amount', 'category'];
    }

    public function handle(AiToolContext $ctx, array $args): array
    {
        $service = new BudgetService();
        $budget = $service->getOrCreateBudget((int) $ctx->event->id);
        $categoryId = null;
        if (!empty($args['category'])) {
            $categoryId = EventBudgetCategory::where('budget_id', $budget->id)->where('name', trim((string) $args['category']))->value('id');
        }
        $expense = $service->createExpense((int) $ctx->event->id, (int) $ctx->user->id, [
            'title'       => $args['title'],
            'planned'     => (int) $args['amount'],
            'category_id' => $categoryId,
            'mode'        => 'fixed',
            'status'      => 'idea',
            'note'        => 'נוסף על ידי ליאור, מפיקת האירוע',
        ]);

        return ['resource' => 'budget', 'expense' => ['id' => $expense['id'], 'title' => $expense['title'], 'planned' => $expense['planned']]];
    }
}
