<?php

namespace App\Services\Ai\Data;

final class AiToolCall
{
    public function __construct(public string $id, public string $name, public array $arguments, public bool $arguments_valid = true)
    {
    }
}
