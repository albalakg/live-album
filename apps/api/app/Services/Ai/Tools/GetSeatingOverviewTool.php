<?php

namespace App\Services\Ai\Tools;

use App\Models\SeatingAssignment;
use App\Models\SeatingPlan;
use App\Models\SeatingTable;

/** Read-only example: how many tables / seats the current event has and how many guests are already seated. */
class GetSeatingOverviewTool extends EventTool
{
    public function name(): string
    {
        return 'get_seating_overview';
    }

    public function description(): string
    {
        return 'Seating status of the current event: number of tables, total seats, seated guests and each table\'s label, seats and used seats.';
    }

    public function parameters(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function handle(AiToolContext $ctx, array $args): array
    {
        $plan = SeatingPlan::where('event_id', $ctx->event->id)->first();
        if (!$plan) {
            return ['tables' => 0, 'seats' => 0, 'seated_guests' => 0, 'list' => []];
        }
        $tables = SeatingTable::where('plan_id', $plan->id)->orderBy('sort_order')->limit(200)->get();
        $seated = SeatingAssignment::where('plan_id', $plan->id)->selectRaw('table_id, COUNT(*) as n')->groupBy('table_id')->pluck('n', 'table_id');

        return [
            'tables'        => $tables->count(),
            'seats'         => (int) $tables->sum('seats'),
            'seated_guests' => (int) $seated->sum(),
            'list'          => $tables->map(fn ($t) => ['label' => $t->label, 'seats' => (int) $t->seats, 'assigned_guests' => (int) ($seated[$t->id] ?? 0)])->all(),
        ];
    }
}
