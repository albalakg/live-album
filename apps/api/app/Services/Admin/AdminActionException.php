<?php

namespace App\Services\Admin;

use RuntimeException;

/** A refused admin action with the HTTP status the API should answer with. */
class AdminActionException extends RuntimeException
{
    public function __construct(string $message, private int $status = 422, private array $data = [])
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function data(): array
    {
        return $this->data;
    }
}
