<?php

namespace App\Services\Seating\Ai;

use App\Services\Ai\Ai;

/**
 * seating.ai.provider: auto | ai | openai | mock
 *  - auto   : the AI layer (xAI Grok) when XAI_API_KEY is set, else OpenAI when OPENAI_API_KEY is set, else the local mock
 *  - ai     : always the AI layer (also its fake driver, for tests)
 *  - openai : the legacy direct OpenAI provider
 */
class SeatingAiProviderFactory
{
    public static function make(): SeatingAiProvider
    {
        if (app()->bound(SeatingAiProvider::class)) {
            return app(SeatingAiProvider::class);
        }

        $provider = (string) config('seating.ai.provider', 'auto');
        $key = (string) config('seating.ai.api_key', '');

        if ($provider === 'ai' && Ai::isAvailable()) {
            return new AiSeatingProvider();
        }
        if ($provider === 'auto' && Ai::hasLiveProvider()) {
            return new AiSeatingProvider();
        }

        if ($provider === 'openai' || ($provider === 'auto' && $key !== '')) {
            if ($key === '') {
                // Explicit openai without a key: fall back to mock rather than failing every run.
                return new MockSeatingProvider();
            }

            return new OpenAiSeatingProvider(
                $key,
                (string) config('seating.ai.model', 'gpt-4o-mini'),
                (string) config('seating.ai.base_url', 'https://api.openai.com/v1'),
                (int) config('seating.ai.timeout', 45)
            );
        }

        return new MockSeatingProvider();
    }
}
