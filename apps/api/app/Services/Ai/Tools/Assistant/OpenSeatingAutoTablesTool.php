<?php

namespace App\Services\Ai\Tools\Assistant;

use App\Services\Ai\Tools\AiToolContext;

/** Opens the seating screen with the "tables by guest count" dialog. Changes nothing by itself. */
class OpenSeatingAutoTablesTool extends AssistantWriteTool
{
    public function name(): string
    {
        return 'open_seating_autotables';
    }

    public function description(): string
    {
        return 'Propose opening the seating screen\'s "add tables by guest count" tool when there are not enough seats. The host confirms on a card.';
    }

    public function parameters(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function handle(AiToolContext $ctx, array $args): array
    {
        return ['resource' => 'seating', 'navigate' => '/event/seating?autotables=1'];
    }
}
