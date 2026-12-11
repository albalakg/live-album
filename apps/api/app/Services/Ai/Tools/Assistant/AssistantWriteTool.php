<?php

namespace App\Services\Ai\Tools\Assistant;

use App\Services\Ai\Tools\EventTool;

/**
 * A tool that changes data (or hands a draft to another screen). The agent loop never runs it: it becomes an action
 * card, and AssistantService executes it with confirmed: true only after the host taps "אישור".
 */
abstract class AssistantWriteTool extends EventTool
{
    public function requiresConfirmation(): bool
    {
        return true;
    }

    /** Argument keys the host may edit on the card before confirming. */
    public function editable(): array
    {
        return [];
    }
}
