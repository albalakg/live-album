<?php

namespace App\Services\Ai\Tools\Assistant;

use App\Models\EventGuest;
use App\Models\EventGuestGroup;
use App\Services\Assistant\AssistantTurn;
use App\Services\Enums\EventGuestStatusEnum;
use App\Services\Ai\Tools\AiToolContext;
use App\Services\Ai\Tools\EventTool;

/** Find guests of the current event by (part of) a name or group. Never returns phone numbers or emails. */
class LookupGuestTool extends EventTool
{
    public const STATUS_LABELS = [
        EventGuestStatusEnum::INVITED   => 'pending',
        EventGuestStatusEnum::CONFIRMED => 'confirmed',
        EventGuestStatusEnum::DECLINED  => 'declined',
        EventGuestStatusEnum::MAYBE     => 'maybe',
        EventGuestStatusEnum::CANCELLED => 'cancelled',
    ];

    public function name(): string
    {
        return 'lookup_guest';
    }

    public function description(): string
    {
        return 'Find guests of the current event by part of a name or a group name. Returns up to 8 matches with RSVP status, party size, side and group (no phone numbers).';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => ['query' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 60]],
            'required' => ['query'],
            'additionalProperties' => false,
        ];
    }

    public function handle(AiToolContext $ctx, array $args): array
    {
        app(AssistantTurn::class)->source('אורחים');
        $q = trim((string) $args['query']);
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        $groups = EventGuestGroup::where('event_id', $ctx->event->id)->pluck('name', 'id');
        $groupIds = $groups->filter(fn ($n) => mb_stripos((string) $n, $q) !== false)->keys()->all();

        $rows = EventGuest::where('event_id', $ctx->event->id)
            ->where(fn ($w) => $w->where('full_name', 'like', $like)->orWhereIn('group_id', $groupIds ?: [0]))
            ->orderBy('full_name')->limit(8)->get(['full_name', 'status', 'party_size', 'side', 'group_id']);

        return [
            'matches' => $rows->map(fn (EventGuest $g) => [
                'name'       => $g->full_name,
                'status'     => self::STATUS_LABELS[(int) $g->status] ?? 'pending',
                'party_size' => (int) $g->party_size,
                'side'       => $g->side,
                'group'      => $g->group_id ? ($groups[$g->group_id] ?? null) : null,
            ])->all(),
            'truncated' => $rows->count() >= 8,
        ];
    }
}
