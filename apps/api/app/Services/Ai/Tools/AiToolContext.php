<?php

namespace App\Services\Ai\Tools;

use App\Models\Event;
use App\Models\User;

/** Who the tool runs for. Built by the runner from forUser()/forEvent(); never from model output. */
final class AiToolContext
{
    public function __construct(public User $user, public ?Event $event, public string $feature)
    {
    }
}
