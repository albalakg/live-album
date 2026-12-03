<?php

namespace App\Services\Ai\Support;

use App\Services\Ai\Data\AiUsage;

/** Mutable state of one run. */
final class RunState
{
    public AiUsage $usage;

    public int $steps = 0;

    public ?string $response_id = null;

    public function __construct(public string $model, public string $tier)
    {
        $this->usage = new AiUsage();
    }
}
