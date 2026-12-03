<?php

namespace App\Services\Ai\Data;

/**
 * Outcome of a tool loop.
 * `pending` lists tool calls that need the user's confirmation (name, arguments); nothing was executed for them.
 * `tool_log` is a redacted trace: tool name, status (ok|denied|invalid_arguments|pending_confirmation|error).
 */
final class AgentResult
{
    public function __construct(
        public string $text,
        public array $pending,
        public array $tool_log,
        public int $steps,
        public AiUsage $usage,
        public string $model,
        public float $cost_usd,
        public int $latency_ms,
        public ?int $log_id = null,
    ) {
    }

    public function needsConfirmation(): bool
    {
        return $this->pending !== [];
    }
}
