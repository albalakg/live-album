<?php

namespace App\Services\Ai\Tools;

use App\Services\Ai\Contracts\AiTool;
use App\Services\Ai\Exceptions\AiAuthorizationException;
use App\Services\Events\EventService;
use Throwable;

/**
 * Base for tools that work on the event in the context. authorize() reuses EventService::assertEventAccess
 * (owner of an active event, or admin) - the same check the REST endpoints use. The event id is never an argument.
 */
abstract class EventTool implements AiTool
{
    public function requiresConfirmation(): bool
    {
        return false;
    }

    public function authorize(AiToolContext $ctx, array $args): void
    {
        if (!$ctx->event) {
            throw new AiAuthorizationException('This tool needs an event', 'ai_tool_forbidden');
        }
        try {
            (new EventService())->assertEventAccess((int) $ctx->event->id, (int) $ctx->user->id);
        } catch (Throwable) {
            throw new AiAuthorizationException('You do not have access to this event', 'ai_tool_forbidden');
        }
    }
}
