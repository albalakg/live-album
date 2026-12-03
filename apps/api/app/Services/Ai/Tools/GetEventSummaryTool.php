<?php

namespace App\Services\Ai\Tools;

use App\Models\EventGuest;
use App\Services\Enums\EventGuestStatusEnum;

/** Read-only example: headline facts about the current event (counts only, no guest names or phones). */
class GetEventSummaryTool extends EventTool
{
    public function name(): string
    {
        return 'get_event_summary';
    }

    public function description(): string
    {
        return 'Summary of the current event: name, type, date and guest counts by RSVP status (invitations and head count).';
    }

    public function parameters(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function handle(AiToolContext $ctx, array $args): array
    {
        $e = $ctx->event;
        $rows = EventGuest::where('event_id', $e->id)
            ->selectRaw('status, COUNT(*) as invitations, COALESCE(SUM(party_size),0) as people')
            ->groupBy('status')->get()->keyBy('status');

        $labels = [
            EventGuestStatusEnum::INVITED   => 'invited',
            EventGuestStatusEnum::CONFIRMED => 'confirmed',
            EventGuestStatusEnum::DECLINED  => 'declined',
            EventGuestStatusEnum::MAYBE     => 'maybe',
            EventGuestStatusEnum::CANCELLED => 'cancelled',
        ];
        $guests = [];
        foreach ($labels as $status => $label) {
            $guests[$label] = ['invitations' => (int) ($rows[$status]->invitations ?? 0), 'people' => (int) ($rows[$status]->people ?? 0)];
        }

        return [
            'name'      => $e->name,
            'type'      => $e->event_type,
            'starts_at' => $e->starts_at ? (string) $e->starts_at : null,
            'guests'    => $guests,
        ];
    }
}
