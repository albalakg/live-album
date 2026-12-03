<?php

namespace App\Services\Ai\Exceptions;

/** The model provider failed (after retries). HTTP 502/503. The upstream body is never exposed. */
class AiProviderException extends AiException
{
    public function __construct(string $code, private ?int $upstream_status = null, ?string $message = null)
    {
        $status = in_array($code, ['rate_limited', 'unavailable', 'timeout'], true) ? 503 : 502;
        parent::__construct($message ?? 'The AI service is temporarily unavailable', $status, 'ai_' . $code);
    }

    public function upstreamStatus(): ?int
    {
        return $this->upstream_status;
    }

    /** Short code without the ai_ prefix, for the usage log. */
    public function reason(): string
    {
        return substr($this->errorCode(), 3);
    }
}
