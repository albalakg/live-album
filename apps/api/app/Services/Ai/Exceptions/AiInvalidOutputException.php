<?php

namespace App\Services\Ai\Exceptions;

/** The model answered but not in the shape the feature needs (bad JSON, schema violation, truncated, too many steps). */
class AiInvalidOutputException extends AiException
{
    public function __construct(string $code = 'invalid_output', array $errors = [])
    {
        parent::__construct('The AI returned an unusable answer', 502, 'ai_' . $code, $errors ? ['errors' => array_slice($errors, 0, 5)] : []);
    }

    public function reason(): string
    {
        return substr($this->errorCode(), 3);
    }
}
