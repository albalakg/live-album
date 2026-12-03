<?php

namespace App\Services\Ai\Data;

final class AiUsage
{
    public function __construct(
        public int $input_tokens = 0,
        public int $cached_tokens = 0,
        public int $output_tokens = 0,
        public int $reasoning_tokens = 0,
        public ?float $provider_cost_usd = null,
    ) {
    }

    public function add(AiUsage $o): void
    {
        $this->input_tokens += $o->input_tokens;
        $this->cached_tokens += $o->cached_tokens;
        $this->output_tokens += $o->output_tokens;
        $this->reasoning_tokens += $o->reasoning_tokens;
        if ($o->provider_cost_usd !== null) {
            $this->provider_cost_usd = ($this->provider_cost_usd ?? 0.0) + $o->provider_cost_usd;
        }
    }

    public function totalTokens(): int
    {
        return $this->input_tokens + $this->output_tokens;
    }

    public function toArray(): array
    {
        return [
            'input_tokens'     => $this->input_tokens,
            'cached_tokens'    => $this->cached_tokens,
            'output_tokens'    => $this->output_tokens,
            'reasoning_tokens' => $this->reasoning_tokens,
        ];
    }
}
