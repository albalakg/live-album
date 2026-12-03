<?php

namespace App\Services\Seating\Ai;

use App\Services\Ai\Ai;
use App\Services\Ai\AiFeature;
use App\Services\Ai\Data\AiMessage;

/**
 * Smart arrange on the shared AI layer (xAI Grok; feature "seating_arrange" in config/ai.php).
 * Same prompt and same result shape as the old OpenAI provider; the model, retries, caps and usage log come from the layer.
 */
class AiSeatingProvider implements RunAwareSeatingProvider
{
    public const FEATURE = 'seating_arrange';

    private ?int $event_id = null;

    private ?int $user_id = null;

    public function name(): string
    {
        return Ai::client()->name();
    }

    public function model(): string
    {
        return AiFeature::fromConfig(self::FEATURE)?->model() ?? '';
    }

    public function forRun(int $event_id, int $user_id): static
    {
        $clone = clone $this;
        $clone->event_id = $event_id;
        $clone->user_id = $user_id;

        return $clone;
    }

    public function propose(array $input): array
    {
        $result = Ai::feature(self::FEATURE)
            ->forUser($this->user_id)
            ->forEvent($this->event_id)
            ->json(self::schema(), [
                AiMessage::system(SeatingAiPrompt::system()),
                AiMessage::user(SeatingAiPrompt::user($input)),
            ], 'seating_proposal');

        return [
            'assignments' => $result->data['assignments'],
            'unplaced'    => $result->data['unplaced'] ?? [],
            'tokens_in'   => $result->usage->input_tokens,
            'tokens_out'  => $result->usage->output_tokens,
            'model'       => $result->model,
            'cost_usd'    => $result->cost_usd,
        ];
    }

    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'assignments' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'properties' => ['guest_id' => ['type' => 'integer'], 'table_id' => ['type' => 'integer'], 'reason' => ['type' => 'string']],
                    'required' => ['guest_id', 'table_id', 'reason'],
                    'additionalProperties' => false,
                ]],
                'unplaced' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'properties' => ['guest_id' => ['type' => 'integer'], 'reason' => ['type' => 'string']],
                    'required' => ['guest_id', 'reason'],
                    'additionalProperties' => false,
                ]],
            ],
            'required' => ['assignments', 'unplaced'],
            'additionalProperties' => false,
        ];
    }
}
