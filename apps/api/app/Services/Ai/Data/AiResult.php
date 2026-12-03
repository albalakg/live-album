<?php

namespace App\Services\Ai\Data;

/** What a feature call returns. `data` is the validated JSON (json()), `text` the plain answer (text()). */
final class AiResult
{
    public function __construct(
        public ?array $data,
        public string $text,
        public AiUsage $usage,
        public string $model,
        public float $cost_usd,
        public int $latency_ms,
        public ?int $log_id = null,
    ) {
    }

    /** Array shape used by the legacy provider interfaces. */
    public function meta(): array
    {
        return [
            'tokens_in'  => $this->usage->input_tokens,
            'tokens_out' => $this->usage->output_tokens,
            'model'      => $this->model,
            'cost_usd'   => $this->cost_usd,
        ];
    }
}
