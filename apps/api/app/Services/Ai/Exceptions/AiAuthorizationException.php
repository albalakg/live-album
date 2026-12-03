<?php

namespace App\Services\Ai\Exceptions;

/** The signed-in user may not use this event / tool / feature. HTTP 403. */
class AiAuthorizationException extends AiException
{
    public function __construct(string $message = 'Not allowed', string $code = 'ai_forbidden', array $payload = [])
    {
        parent::__construct($message, 403, $code, $payload);
    }
}
