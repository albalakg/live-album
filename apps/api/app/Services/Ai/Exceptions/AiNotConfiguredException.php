<?php

namespace App\Services\Ai\Exceptions;

/** AI is switched off, the key is missing or the feature is unknown. HTTP 503. */
class AiNotConfiguredException extends AiException
{
    public function __construct(string $message = 'AI is not available', string $code = 'ai_not_configured')
    {
        parent::__construct($message, 503, $code);
    }
}
