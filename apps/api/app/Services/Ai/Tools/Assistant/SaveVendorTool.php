<?php

namespace App\Services\Ai\Tools\Assistant;

use App\Services\Ai\Tools\AiToolContext;
use App\Services\Vendors\EventVendorService;

class SaveVendorTool extends AssistantWriteTool
{
    public function name(): string
    {
        return 'save_vendor';
    }

    public function description(): string
    {
        return 'Propose saving a vendor (id from search_vendors) to the host\'s "my vendors" list. The host confirms on a card.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => ['vendor_id' => ['type' => 'integer', 'minimum' => 1]],
            'required' => ['vendor_id'],
            'additionalProperties' => false,
        ];
    }

    public function handle(AiToolContext $ctx, array $args): array
    {
        $row = (new EventVendorService())->save((int) $ctx->event->id, (int) $ctx->user->id, ['vendor_id' => (int) $args['vendor_id']]);

        return ['resource' => 'vendors', 'event_vendor' => ['id' => $row['id'] ?? null, 'status' => $row['status'] ?? 'saved']];
    }
}
