<?php

namespace App\Services\Ai\Drivers;

use App\Services\Ai\Contracts\AiClient;
use App\Services\Ai\Data\AiRequest;
use App\Services\Ai\Data\AiResponse;
use App\Services\Ai\Data\AiToolCall;
use App\Services\Ai\Data\AiUsage;
use App\Services\Ai\Exceptions\AiNotConfiguredException;
use App\Services\Ai\Exceptions\AiProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * xAI Grok through the Responses API (POST /v1/responses; Chat Completions is deprecated by xAI).
 * Stateless (store=false): a tool loop resends the previous output items instead of using previous_response_id.
 * Retries 429 / 5xx / connection errors with exponential backoff + jitter and honours Retry-After.
 */
class XaiDriver implements AiClient
{
    /** @param array $config config('ai.xai') */
    public function __construct(private array $config)
    {
    }

    public function name(): string
    {
        return 'xai';
    }

    public function complete(AiRequest $request): AiResponse
    {
        $key = (string) ($this->config['api_key'] ?? '');
        if ($key === '') {
            throw new AiNotConfiguredException('AI is not configured on this server', 'ai_no_api_key');
        }

        $body = $this->body($request);
        $url = rtrim((string) $this->config['base_url'], '/') . '/responses';
        $timeout = $request->timeout ?? (int) ($this->config['timeout'] ?? 45);
        $max_retries = max(0, $request->retries ?? (int) ($this->config['retries'] ?? 2));

        $last = null;
        for ($attempt = 0; $attempt <= $max_retries; $attempt++) {
            try {
                $res = Http::withToken($key)->acceptJson()->asJson()
                    ->connectTimeout((int) ($this->config['connect_timeout'] ?? 5))
                    ->timeout($timeout)
                    ->post($url, $body);
            } catch (ConnectionException $e) {
                $last = new AiProviderException(str_contains(strtolower($e->getMessage()), 'timed out') ? 'timeout' : 'unavailable');
                $this->backoff($attempt, null, $max_retries);
                continue;
            }

            if ($res->successful()) {
                return $this->parse($res, $request);
            }

            $status = $res->status();
            if ($status === 429 || $status >= 500) {
                $last = new AiProviderException($status === 429 ? 'rate_limited' : 'unavailable', $status);
                $this->backoff($attempt, $res, $max_retries);
                continue;
            }

            throw $this->permanent($res);
        }

        throw $last ?? new AiProviderException('unavailable');
    }

    /** Request body. Public for tests. */
    public function body(AiRequest $r): array
    {
        $body = [
            'model'             => $r->model,
            'input'             => $this->input($r->input),
            'store'             => (bool) ($this->config['store'] ?? false),
            'max_output_tokens' => $r->max_output_tokens,
        ];
        if ($r->temperature !== null) {
            $body['temperature'] = $r->temperature;
        }
        // Same key -> same server -> prompt-cache hits for the stable prefix.
        if ($r->cache_key) {
            $body['prompt_cache_key'] = $r->cache_key;
        }
        if ($r->json_schema) {
            $body['text'] = ['format' => [
                'type'   => 'json_schema',
                'name'   => preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($r->json_schema['name'] ?? 'result')),
                'strict' => true,
                'schema' => $r->json_schema['schema'],
            ]];
        } elseif ($r->json_object) {
            $body['text'] = ['format' => ['type' => 'json_object']];
        }
        if ($r->tools) {
            $body['tools'] = array_map(fn ($t) => [
                'type'        => 'function',
                'name'        => $t['name'],
                'description' => $t['description'],
                'parameters'  => $t['parameters'],
            ], $r->tools);
            $body['tool_choice'] = 'auto';
            $body['parallel_tool_calls'] = false;
            // Reasoning is sent back with the tool results so the loop keeps its cache and its train of thought.
            $body['include'] = ['reasoning.encrypted_content'];
        }

        return $body;
    }

    private function input(array $items): array
    {
        $out = [];
        foreach ($items as $m) {
            if (isset($m['type']) && !isset($m['role'])) {
                $out[] = $m; // raw item from the previous step

                continue;
            }
            if (is_string($m['content'])) {
                $out[] = ['role' => $m['role'], 'content' => $m['content']];

                continue;
            }
            $parts = [];
            foreach ($m['content'] as $p) {
                $parts[] = ($p['type'] ?? '') === 'image'
                    ? ['type' => 'input_image', 'image_url' => $p['url'], 'detail' => $p['detail'] ?? 'high']
                    : ['type' => 'input_text', 'text' => (string) ($p['text'] ?? '')];
            }
            $out[] = ['role' => $m['role'], 'content' => $parts];
        }

        return $out;
    }

    private function parse(Response $res, AiRequest $request): AiResponse
    {
        $json = $res->json();
        if (!is_array($json) || ($json['status'] ?? 'completed') === 'failed' || !empty($json['error'])) {
            Log::warning('[ai] xai response failed', ['feature' => $request->feature, 'code' => data_get($json, 'error.code')]);
            throw new AiProviderException('bad_response', $res->status());
        }

        $text = '';
        $calls = [];
        foreach ((array) ($json['output'] ?? []) as $item) {
            $type = $item['type'] ?? null;
            if ($type === 'message') {
                foreach ((array) ($item['content'] ?? []) as $c) {
                    if (($c['type'] ?? null) === 'output_text') {
                        $text .= (string) ($c['text'] ?? '');
                    }
                }
            } elseif ($type === 'function_call') {
                $args = json_decode((string) ($item['arguments'] ?? '{}'), true);
                $calls[] = new AiToolCall(
                    (string) ($item['call_id'] ?? $item['id'] ?? ''),
                    (string) ($item['name'] ?? ''),
                    is_array($args) ? $args : [],
                    is_array($args)
                );
            }
        }

        $u = (array) ($json['usage'] ?? []);
        $ticks = $u['cost_in_usd_ticks'] ?? null; // 1 tick = 1e-10 USD
        $usage = new AiUsage(
            (int) ($u['input_tokens'] ?? 0),
            (int) data_get($u, 'input_tokens_details.cached_tokens', 0),
            (int) ($u['output_tokens'] ?? 0),
            (int) data_get($u, 'output_tokens_details.reasoning_tokens', 0),
            is_numeric($ticks) ? ((float) $ticks) / 1e10 : null
        );

        return new AiResponse(
            $text,
            $calls,
            $usage,
            (string) ($json['model'] ?? $request->model),
            isset($json['id']) ? (string) $json['id'] : null,
            ($json['status'] ?? null) === 'incomplete',
            array_values((array) ($json['output'] ?? []))
        );
    }

    private function permanent(Response $res): AiProviderException
    {
        $status = $res->status();
        // Log the error code only: the body can echo parts of the prompt.
        Log::warning('[ai] xai request rejected', ['status' => $status, 'code' => data_get($res->json(), 'code') ?? data_get($res->json(), 'error.code')]);

        $code = match (true) {
            in_array($status, [401, 403], true) => 'auth',
            $status === 404 => 'model_not_found',
            default => 'bad_request',
        };

        return new AiProviderException($code, $status);
    }

    private function backoff(int $attempt, ?Response $res, int $max_retries): void
    {
        if ($attempt >= $max_retries) {
            return;
        }
        $base = (int) ($this->config['backoff_ms'] ?? 500);
        $cap = (int) ($this->config['max_backoff_ms'] ?? 8000);
        $ms = min($cap, $base * (2 ** $attempt));
        $ms += $ms > 0 ? random_int(0, (int) ($ms / 4)) : 0;
        $retry_after = $res?->header('Retry-After');
        if ($retry_after !== null && $retry_after !== '' && is_numeric($retry_after)) {
            $ms = max($ms, min($cap, (int) ((float) $retry_after * 1000)));
        }
        if ($ms > 0 && $base > 0) {
            usleep($ms * 1000);
        }
    }
}
