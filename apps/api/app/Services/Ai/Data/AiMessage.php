<?php

namespace App\Services\Ai\Data;

use InvalidArgumentException;

/**
 * Message builders. A message is a plain array: ['role' => system|user|assistant, 'content' => string | parts[]].
 * Parts: ['type' => 'text', 'text' => ...] or ['type' => 'image', 'url' => https-url | data-uri, 'detail' => low|high|auto].
 */
final class AiMessage
{
    public static function system(string $text): array
    {
        return ['role' => 'system', 'content' => $text];
    }

    public static function user(string $text): array
    {
        return ['role' => 'user', 'content' => $text];
    }

    public static function assistant(string $text): array
    {
        return ['role' => 'assistant', 'content' => $text];
    }

    /** User message with a prompt and one or more images (AiImage or already-built image parts). */
    public static function userWithImages(string $text, array $images): array
    {
        $parts = [['type' => 'text', 'text' => $text]];
        foreach ($images as $img) {
            $parts[] = $img instanceof AiImage ? $img->toPart() : $img;
        }

        return ['role' => 'user', 'content' => $parts];
    }

    /** Throws when the array is not a usable message list. */
    public static function assertValid(array $messages): void
    {
        if ($messages === []) {
            throw new InvalidArgumentException('At least one message is required');
        }
        foreach ($messages as $m) {
            if (!is_array($m)) {
                throw new InvalidArgumentException('Invalid message');
            }
            // Raw provider items (tool loop) have a "type" instead of a role.
            if (isset($m['type']) && !isset($m['role'])) {
                continue;
            }
            if (!in_array($m['role'] ?? null, ['system', 'user', 'assistant'], true)) {
                throw new InvalidArgumentException('Invalid message role');
            }
            if (!is_string($m['content'] ?? null) && !is_array($m['content'] ?? null)) {
                throw new InvalidArgumentException('Invalid message content');
            }
        }
    }

    /**
     * Stable prefix for prompt caching: all system messages first (in the order given), then the rest in order.
     * Put the static instructions in system messages and the per-request data in user messages.
     */
    public static function cacheOrdered(array $messages): array
    {
        $system = array_values(array_filter($messages, fn ($m) => ($m['role'] ?? null) === 'system'));
        $rest = array_values(array_filter($messages, fn ($m) => ($m['role'] ?? null) !== 'system'));

        return array_merge($system, $rest);
    }
}
