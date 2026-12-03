<?php

namespace App\Services\Ai\Support;

use App\Services\Ai\Data\AiUsage;

/** Cost in USD. The provider's own figure wins; otherwise config/ai.php 'pricing' (per 1M tokens). */
class AiPricing
{
    /** @return array{0: float, 1: string} [usd, source: provider|estimate] */
    public static function cost(string $model, AiUsage $u): array
    {
        if ($u->provider_cost_usd !== null) {
            return [round($u->provider_cost_usd, 6), 'provider'];
        }

        return [round(self::estimate($model, $u->input_tokens, $u->cached_tokens, $u->output_tokens), 6), 'estimate'];
    }

    public static function estimate(string $model, int $input, int $cached, int $output): float
    {
        $table = (array) config('ai.pricing', []);
        $p = $table[$model] ?? $table['default'] ?? ['input' => 2.0, 'cached' => 0.5, 'output' => 6.0];
        if (isset($p['long_context_at'], $p['long_context']) && $input >= (int) $p['long_context_at']) {
            $p = array_merge($p, $p['long_context']);
        }
        $cached = min($cached, $input);

        return (($input - $cached) * (float) $p['input'] + $cached * (float) ($p['cached'] ?? $p['input']) + $output * (float) $p['output']) / 1e6;
    }
}
