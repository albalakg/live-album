<?php

namespace App\Services\Messaging\Ai;

use App\Services\Ai\Ai;

/**
 * whatsapp_messaging.ai.provider: auto | ai | openai | mock | rules
 *  - auto   : the AI layer (xAI Grok) when XAI_API_KEY is set, else OpenAI when a key exists, otherwise rules only (IntentParser)
 *  - ai     : always the AI layer (also its fake driver, for tests)
 *  - mock   : deterministic QA classifier
 * Tests never reach a real model unless a classifier is bound in the container or the provider is set to ai/mock.
 */
class ReplyClassifierFactory
{
    public static function make(): ?ReplyClassifier
    {
        if (app()->bound(ReplyClassifier::class)) {
            return app(ReplyClassifier::class);
        }
        $cfg = (array) config('whatsapp_messaging.ai', []);
        $provider = (string) ($cfg['provider'] ?? 'auto');
        $key = (string) ($cfg['api_key'] ?? '');
        if ($provider === 'mock') {
            return new MockReplyClassifier();
        }
        if ($provider === 'ai') {
            return Ai::isAvailable() ? new AiReplyClassifier() : null;
        }
        if ($provider === 'rules' || app()->environment('testing')) {
            return null;
        }
        if ($provider === 'auto' && Ai::hasLiveProvider()) {
            return new AiReplyClassifier();
        }
        if (in_array($provider, ['auto', 'openai'], true) && $key !== '') {
            return new OpenAiReplyClassifier($key, (string) ($cfg['model'] ?? 'gpt-4o-mini'), (string) ($cfg['base_url'] ?? 'https://api.openai.com/v1'), (int) ($cfg['timeout'] ?? 8));
        }

        return null;
    }

    public static function name(): string
    {
        return self::make()?->name() ?? 'rules';
    }
}
