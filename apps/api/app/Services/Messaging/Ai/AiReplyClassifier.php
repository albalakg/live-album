<?php

namespace App\Services\Messaging\Ai;

use App\Services\Ai\Ai;
use App\Services\Ai\AiFeature;
use App\Services\Ai\Data\AiMessage;

/**
 * Free-text reply classifier on the shared AI layer (xAI Grok; feature "guest_parser" in config/ai.php).
 * Same prompt and the same sanitize() as the old OpenAI classifier. Runs from the webhook: no user, no caps,
 * short timeout, no retries; any failure throws and InboundService falls back to the Hebrew rules.
 */
class AiReplyClassifier implements ReplyClassifier
{
    public const FEATURE = 'guest_parser';

    public function name(): string
    {
        return Ai::client()->name();
    }

    public function model(): ?string
    {
        return AiFeature::fromConfig(self::FEATURE)?->model();
    }

    public function classify(string $text, array $context): array
    {
        $result = Ai::feature(self::FEATURE)
            ->asSystem()
            ->forEvent(isset($context['event_id']) ? (int) $context['event_id'] : null)
            ->json(null, [
                AiMessage::system(ReplyClassifierPrompt::system()),
                AiMessage::user(ReplyClassifierPrompt::user($text, $context)),
            ]);

        return ReplyClassifierPrompt::sanitize($result->data, $context);
    }
}
