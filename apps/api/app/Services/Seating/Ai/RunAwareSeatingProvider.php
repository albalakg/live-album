<?php

namespace App\Services\Seating\Ai;

/**
 * Optional extension of SeatingAiProvider: providers that need to know who runs the arrange (usage log, caps)
 * get the event and the user before propose(). Plain providers (mock, OpenAI, test doubles) are untouched.
 */
interface RunAwareSeatingProvider extends SeatingAiProvider
{
    public function forRun(int $event_id, int $user_id): static;
}
