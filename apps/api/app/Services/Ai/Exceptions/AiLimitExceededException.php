<?php

namespace App\Services\Ai\Exceptions;

/** A monthly call/token cap or the per-minute rate limit was hit. HTTP 429. */
class AiLimitExceededException extends AiException
{
    public function __construct(string $message, array $payload = [])
    {
        parent::__construct($message, 429, 'ai_limit_exceeded', $payload);
    }
}
