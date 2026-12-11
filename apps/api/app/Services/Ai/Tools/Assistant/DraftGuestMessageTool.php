<?php

namespace App\Services\Ai\Tools\Assistant;

use App\Services\Ai\Tools\AiToolContext;

/**
 * A message DRAFT for guests. Confirming it NEVER sends anything: it only hands the text + audience to the existing
 * messaging screen ("הודעה חופשית" composer), where the host reviews and sends as usual (quota, opt-outs, approval).
 */
class DraftGuestMessageTool extends AssistantWriteTool
{
    public const AUDIENCES = ['pending', 'coming', 'declined', 'all']; // same keys as the messaging composer (pending = no answer + maybe)

    public function name(): string
    {
        return 'draft_guest_message';
    }

    public function description(): string
    {
        return 'Propose a WhatsApp message draft for a guest audience (pending = did not answer yet or answered maybe). Write warm, short Hebrew. Use {{first_name}} for the guest\'s first name and {{rsvp_link}} for their personal RSVP link. It is never sent from here: the host reviews it in the messaging screen.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'audience' => ['type' => 'string', 'enum' => self::AUDIENCES],
                'text'     => ['type' => 'string', 'minLength' => 10, 'maxLength' => 1000],
            ],
            'required' => ['audience', 'text'],
            'additionalProperties' => false,
        ];
    }

    public function editable(): array
    {
        return ['audience', 'text'];
    }

    public function handle(AiToolContext $ctx, array $args): array
    {
        return [
            'resource' => 'messaging',
            'sent'     => false,
            'handoff'  => ['key' => 'custom_manual', 'audience' => $args['audience'], 'text' => $args['text']],
        ];
    }
}
