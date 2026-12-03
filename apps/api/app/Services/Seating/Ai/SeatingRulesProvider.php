<?php

namespace App\Services\Seating\Ai;

/**
 * A provider that translates requests into seating rules (SeatingAiPrompt::rulesSchema) instead of seating guests itself.
 * SeatingAiService then compiles the rules (SeatingRulesCompiler) and the packer does the seating.
 */
interface SeatingRulesProvider extends SeatingAiProvider
{
    /**
     * @param array $input see SeatingAiService::rulesInput
     * @return array ['rules' => [...], 'unresolved' => [...], 'summary' => string,
     *                'tokens_in' => int, 'tokens_out' => int, 'model' => string, 'cost_usd' => ?float, 'latency_ms' => ?int]
     * @throws \Throwable on provider failure (run is marked failed and not counted)
     */
    public function rules(array $input): array;
}
