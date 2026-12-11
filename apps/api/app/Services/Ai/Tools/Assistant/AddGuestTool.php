<?php

namespace App\Services\Ai\Tools\Assistant;

use App\Services\Ai\Tools\AiToolContext;
use App\Services\Enums\EventGuestStatusEnum;
use App\Services\Guests\GuestCrmService;

class AddGuestTool extends AssistantWriteTool
{
    public const STATUS = [
        'pending'   => EventGuestStatusEnum::INVITED,
        'confirmed' => EventGuestStatusEnum::CONFIRMED,
        'maybe'     => EventGuestStatusEnum::MAYBE,
        'declined'  => EventGuestStatusEnum::DECLINED,
    ];

    public function name(): string
    {
        return 'add_guest';
    }

    public function description(): string
    {
        return 'Propose adding one invitation (a person or a family) to the guest list. The host confirms on a card. Never invent a phone number.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'full_name'  => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                'party_size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30],
                'side'       => ['type' => 'string', 'enum' => ['bride', 'groom', 'shared']],
                'status'     => ['type' => 'string', 'enum' => array_keys(self::STATUS)],
            ],
            'required' => ['full_name'],
            'additionalProperties' => false,
        ];
    }

    public function editable(): array
    {
        return ['full_name', 'party_size', 'side', 'status'];
    }

    public function handle(AiToolContext $ctx, array $args): array
    {
        $data = [
            'full_name'  => $args['full_name'],
            'party_size' => (int) ($args['party_size'] ?? 1),
            'status'     => self::STATUS[$args['status'] ?? 'pending'] ?? EventGuestStatusEnum::INVITED,
        ];
        if (!empty($args['side'])) {
            $data['side'] = $args['side'];
        }
        $guest = (new GuestCrmService())->create((int) $ctx->event->id, (int) $ctx->user->id, $data);

        return ['resource' => 'guests', 'guest' => $guest];
    }
}
