<?php

namespace App\Services\Ai\Data;

final class AiResponse
{
    /**
     * @param AiToolCall[] $tool_calls
     * @param array $output_items raw provider output items, resent verbatim in the next step of a tool loop
     */
    public function __construct(
        public string $text = '',
        public array $tool_calls = [],
        public ?AiUsage $usage = null,
        public string $model = '',
        public ?string $id = null,
        public bool $truncated = false,
        public array $output_items = [],
    ) {
        $this->usage ??= new AiUsage();
    }
}
