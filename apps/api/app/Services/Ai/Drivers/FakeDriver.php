<?php

namespace App\Services\Ai\Drivers;

use App\Services\Ai\Contracts\AiClient;
use App\Services\Ai\Data\AiRequest;
use App\Services\Ai\Data\AiResponse;
use App\Services\Ai\Data\AiToolCall;
use App\Services\Ai\Data\AiUsage;
use Closure;
use Throwable;

/**
 * Deterministic stand-in for tests and key-less local work. Queue answers with push(); with an empty queue it
 * returns a stub (a minimal valid object for a json_schema request, "ok" text otherwise). Records every request.
 */
class FakeDriver implements AiClient
{
    /** @var array<int, AiResponse|array|string|Closure|Throwable> */
    private array $queue = [];

    /** @var AiRequest[] */
    public array $requests = [];

    public function name(): string
    {
        return 'fake';
    }

    /**
     * @param AiResponse|array|string|Closure|Throwable $answer
     *   string = text answer; array = JSON answer (encoded) ; ['tool' => name, 'args' => [...]] = a tool call;
     *   Closure(AiRequest): AiResponse|array|string; Throwable = thrown.
     */
    public function push(AiResponse|array|string|Closure|Throwable $answer): self
    {
        $this->queue[] = $answer;

        return $this;
    }

    public function complete(AiRequest $request): AiResponse
    {
        $this->requests[] = $request;
        $answer = array_shift($this->queue);
        if ($answer instanceof Closure) {
            $answer = $answer($request);
        }
        if ($answer instanceof Throwable) {
            throw $answer;
        }
        if ($answer instanceof AiResponse) {
            return $answer;
        }

        $usage = new AiUsage(120, 0, 30);
        if (is_array($answer) && isset($answer['tool'])) {
            $call = new AiToolCall('call_' . count($this->requests), (string) $answer['tool'], (array) ($answer['args'] ?? []));

            return new AiResponse('', [$call], $usage, $request->model, 'fake-' . count($this->requests), false, [[
                'type' => 'function_call', 'call_id' => $call->id, 'name' => $call->name, 'arguments' => json_encode($call->arguments ?: new \stdClass()),
            ]]);
        }
        if ($answer === null) {
            $answer = $request->json_schema ? self::sample($request->json_schema['schema']) : ($request->json_object ? [] : 'ok');
        }
        $text = is_string($answer) ? $answer : json_encode($answer, JSON_UNESCAPED_UNICODE);

        return new AiResponse($text, [], $usage, $request->model, 'fake-' . count($this->requests));
    }

    /** Smallest value that satisfies a schema (required properties only). */
    public static function sample(array $schema): mixed
    {
        if (array_key_exists('const', $schema)) {
            return $schema['const'];
        }
        if (!empty($schema['enum'])) {
            return $schema['enum'][0];
        }
        $type = is_array($schema['type'] ?? null) ? ($schema['type'][0] ?? 'null') : ($schema['type'] ?? 'object');

        return match ($type) {
            'string'  => str_repeat('a', (int) ($schema['minLength'] ?? 0)),
            'integer' => (int) ($schema['minimum'] ?? 0),
            'number'  => (float) ($schema['minimum'] ?? 0),
            'boolean' => false,
            'null'    => null,
            'array'   => array_fill(0, (int) ($schema['minItems'] ?? 0), isset($schema['items']) ? self::sample($schema['items']) : null),
            default   => (function () use ($schema) {
                $o = [];
                foreach ((array) ($schema['required'] ?? []) as $k) {
                    $o[$k] = self::sample((array) ($schema['properties'][$k] ?? []));
                }

                return $o;
            })(),
        };
    }
}
