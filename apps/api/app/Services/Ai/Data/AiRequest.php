<?php

namespace App\Services\Ai\Data;

/** Provider-neutral request. Built by FeatureRunner; drivers translate it to their wire format. */
final class AiRequest
{
    /**
     * @param array $input    messages (see AiMessage) and/or raw provider items from a previous step
     * @param array|null $json_schema ['name' => string, 'schema' => array] for structured output, or null
     * @param bool $json_object  true = any JSON object (no schema)
     * @param array $tools    list of ['name','description','parameters']
     */
    public function __construct(
        public string $model,
        public array $input,
        public ?array $json_schema = null,
        public bool $json_object = false,
        public array $tools = [],
        public int $max_output_tokens = 1024,
        public ?float $temperature = null,
        public ?string $cache_key = null,
        public ?int $timeout = null,
        public ?int $retries = null,
        public string $feature = '',
    ) {
    }

    public function withInput(array $input): self
    {
        $clone = clone $this;
        $clone->input = $input;

        return $clone;
    }

    /** Copy with a JSON output format: schema = ['name','schema'] for structured output, or any-object mode. */
    public function withJson(?array $schema, bool $any_object): self
    {
        $clone = clone $this;
        $clone->json_schema = $schema;
        $clone->json_object = $schema === null && $any_object;

        return $clone;
    }

    public function hasImages(): bool
    {
        foreach ($this->input as $m) {
            if (is_array($m['content'] ?? null)) {
                foreach ($m['content'] as $p) {
                    if (($p['type'] ?? null) === 'image') {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
