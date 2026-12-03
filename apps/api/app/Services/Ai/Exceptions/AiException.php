<?php

namespace App\Services\Ai\Exceptions;

use App\Exceptions\SeatingHttpException;
use Illuminate\Http\JsonResponse;

/**
 * Base class of every AI-layer error. Extends SeatingHttpException so the existing controllers' respond() helper
 * keeps the status + a safe payload; it also renders itself when it reaches the framework handler.
 * Messages are safe to show to the user (never provider internals, keys, prompts).
 */
class AiException extends SeatingHttpException
{
    public function __construct(string $message, int $status = 500, private string $error_code = 'ai_error', array $payload = [])
    {
        parent::__construct($message, $status, ['code' => $error_code] + $payload);
    }

    public function errorCode(): string
    {
        return $this->error_code;
    }

    public function render(): JsonResponse
    {
        $headers = isset($this->payload()['retry_after']) ? ['Retry-After' => (string) $this->payload()['retry_after']] : [];

        return response()->json([
            'message' => $this->getMessage(),
            'status'  => false,
            'data'    => $this->payload(),
        ], $this->status(), $headers);
    }
}
