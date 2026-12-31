<?php

namespace App\Exceptions;

use Exception;

class GiftHttpException extends Exception
{
    public function __construct(string $message, private int $status = 400, private array $payload = [])
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function payload(): array
    {
        return $this->payload;
    }
}
