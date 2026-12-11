<?php

namespace App\Services\Ai;

use App\Models\AiUsageLog;
use App\Models\Event;
use App\Models\User;
use App\Services\Ai\Data\AgentResult;
use App\Services\Ai\Data\AiMessage;
use App\Services\Ai\Data\AiRequest;
use App\Services\Ai\Data\AiResponse;
use App\Services\Ai\Data\AiResult;
use App\Services\Ai\Exceptions\AiAuthorizationException;
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Exceptions\AiInvalidOutputException;
use App\Services\Ai\Exceptions\AiNotConfiguredException;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Support\AiPricing;
use App\Services\Ai\Support\JsonSchemaValidator;
use App\Services\Ai\Support\RunState;
use App\Services\Ai\Support\UsageGuard;
use App\Services\Ai\Tools\AiToolContext;
use App\Services\Events\EventService;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One configured AI feature, bound to a user and event. Every run:
 *   kill-switch -> identity -> event access (same check as the REST API) -> caps -> model call(s) -> validation -> usage log.
 * It stores usage only (never prompts or answers).
 */
class FeatureRunner
{
    private ?User $user = null;

    private ?Event $event = null;

    private bool $system = false;

    private ?string $model_override = null;

    private ?string $cache_key = null;

    public function __construct(private AiManager $manager, private AiFeature $feature)
    {
    }

    public function forUser(User|int|null $user): self
    {
        $this->user = is_int($user) ? User::find($user) : $user;

        return $this;
    }

    public function forEvent(Event|int|null $event): self
    {
        $this->event = is_int($event) ? Event::find($event) : $event;

        return $this;
    }

    /** Run without a signed-in user (webhooks). Only for features with 'system' => true; logged to the event owner, no caps. */
    public function asSystem(): self
    {
        $this->system = true;

        return $this;
    }

    /** Use this model for this run instead of the feature's tier. */
    public function model(string $model): self
    {
        $this->model_override = $model;

        return $this;
    }

    /** Prompt-cache routing key. Default: the feature + event. Reuse one key across the turns of a conversation. */
    public function cacheKey(string $key): self
    {
        $this->cache_key = $key;

        return $this;
    }

    /**
     * Structured output. Pass a JSON schema for a validated result, or null for "any JSON object" (validate it yourself).
     * Messages: static instructions first as system messages, per-request data in user messages (keeps the prompt cacheable).
     *
     * @throws AiException
     */
    public function json(?array $schema, array $messages, ?string $schema_name = null): AiResult
    {
        AiMessage::assertValid($messages);

        return $this->run($messages, function (RunState $s) use ($schema, $messages, $schema_name) {
            $request = $this->request($messages, $s)
                ->withJson($schema ? ['name' => $schema_name ?? $this->feature->name, 'schema' => $schema] : null, $schema === null);
            $res = $this->call($request, $s);
            if ($res->truncated) {
                throw new AiInvalidOutputException('truncated');
            }
            $data = json_decode($this->unfence($res->text), true);
            if (!is_array($data)) {
                throw new AiInvalidOutputException('invalid_json');
            }
            if ($schema && ($errors = JsonSchemaValidator::validate($data, $schema))) {
                throw new AiInvalidOutputException('schema_violation', $errors);
            }

            return fn (int $log_id, float $cost, int $ms) => new AiResult($data, $res->text, $s->usage, $s->model, $cost, $ms, $log_id);
        });
    }

    /** Plain text answer. @throws AiException */
    public function text(array $messages): AiResult
    {
        AiMessage::assertValid($messages);

        return $this->run($messages, function (RunState $s) use ($messages) {
            $res = $this->call($this->request($messages, $s), $s);

            return fn (int $log_id, float $cost, int $ms) => new AiResult(null, trim($res->text), $s->usage, $s->model, $cost, $ms, $log_id);
        });
    }

    /**
     * Tool loop. The model may call allowlisted tools; each runs as the signed-in user (AiToolRegistry).
     * Mutating tools are NOT run: they come back in AgentResult::$pending for the user to confirm.
     *
     * @param string[]|null $tools names to expose (must also be on the feature's allowlist); null = the whole allowlist
     * @throws AiException
     */
    public function agent(array $messages, ?array $tools = null, ?int $max_steps = null): AgentResult
    {
        AiMessage::assertValid($messages);
        $allow = $this->feature->tools();
        $allow = $tools === null ? $allow : array_values(array_intersect($tools, $allow));
        $max_steps = max(1, min($max_steps ?? (int) config('ai.agent.max_steps', 6), 15));

        return $this->run($messages, function (RunState $s) use ($messages, $allow, $max_steps) {
            $registry = $this->manager->tools();
            $definitions = $registry->definitions($allow);
            $request = $this->request($messages, $s);
            $request->tools = $definitions;
            $input = $request->input;
            $ctx = $this->user ? new AiToolContext($this->user, $this->event, $this->feature->name) : null;
            $log = [];
            $pending = [];
            $final = '';

            for ($step = 1; $step <= $max_steps; $step++) {
                $res = $this->call($request->withInput($input), $s);
                if ($res->truncated) {
                    throw new AiInvalidOutputException('truncated');
                }
                if (!$res->tool_calls) {
                    $final = trim($res->text);
                    $step = 0; // finished

                    break;
                }
                if (!$ctx) {
                    throw new AiAuthorizationException('Tools need a signed-in user', 'ai_unauthenticated');
                }

                $input = array_merge($input, $res->output_items);
                foreach ($res->tool_calls as $call) {
                    [$output, $status] = $this->runTool($registry, $call, $ctx, $allow, $pending);
                    $log[] = ['tool' => $call->name, 'status' => $status];
                    $input[] = ['type' => 'function_call_output', 'call_id' => $call->id, 'output' => $output];
                }
                if ($pending) {
                    $step = 0;

                    break;
                }
            }
            if ($step !== 0) {
                throw new AiInvalidOutputException('max_steps');
            }

            return fn (int $log_id, float $cost, int $ms) => new AgentResult($final, $pending, $log, $s->steps, $s->usage, $s->model, $cost, $ms, $log_id);
        });
    }

    // ───────────────────────── internals ─────────────────────────

    /** @return array{0: string, 1: string} [json output for the model, status for the trace] */
    private function runTool($registry, $call, AiToolContext $ctx, array $allow, array &$pending): array
    {
        $max = (int) config('ai.agent.tool_output_max_chars', 12000);
        try {
            if (!$call->arguments_valid) {
                return [json_encode(['error' => 'invalid_arguments']), 'invalid_arguments'];
            }
            if ($registry->requiresConfirmation($call->name)) {
                $registry->check($call->name, $call->arguments, $ctx, $allow); // vet first: never ask to confirm what is not permitted
                $pending[] = ['tool' => $call->name, 'arguments' => $call->arguments, 'call_id' => $call->id];

                return [json_encode(['status' => 'pending_confirmation', 'note' => 'Waiting for the user to confirm. Do not repeat this call.']), 'pending_confirmation'];
            }
            $json = (string) json_encode($registry->execute($call->name, $call->arguments, $ctx, $allow), JSON_UNESCAPED_UNICODE);

            return strlen($json) > $max ? [json_encode(['error' => 'result_too_large']), 'error'] : [$json, 'ok'];
        } catch (AiAuthorizationException $e) {
            Log::notice('[ai] tool denied', ['feature' => $this->feature->name, 'tool' => $call->name, 'user_id' => $ctx->user->id, 'code' => $e->errorCode()]);

            return [json_encode(['error' => 'not_allowed']), 'denied'];
        } catch (AiException $e) {
            return [json_encode(['error' => $e->errorCode()]), 'invalid_arguments'];
        } catch (Throwable $e) {
            Log::error('[ai] tool failed', ['feature' => $this->feature->name, 'tool' => $call->name, 'error' => get_class($e)]);

            return [json_encode(['error' => 'tool_failed']), 'error'];
        }
    }

    private function request(array $messages, RunState $s): AiRequest
    {
        $f = $this->feature;

        return new AiRequest(
            model: $s->model,
            input: AiMessage::cacheOrdered($messages),
            max_output_tokens: (int) $f->get('max_output_tokens', 1024),
            temperature: $f->get('temperature') !== null ? (float) $f->get('temperature') : null,
            cache_key: $this->cache_key ?? 'snapshare:' . $f->name . ':' . ($this->event?->id ?? 'none'),
            timeout: $f->get('timeout') !== null ? (int) $f->get('timeout') : null,
            retries: $f->get('retries') !== null ? (int) $f->get('retries') : null,
            feature: $f->name,
        );
    }

    private function call(AiRequest $request, RunState $s): AiResponse
    {
        $res = $this->manager->client()->complete($request);
        $s->usage->add($res->usage);
        $s->steps++;
        $s->model = $res->model !== '' ? $res->model : $s->model;
        $s->response_id = $res->id ?? $s->response_id;

        return $res;
    }

    /**
     * Shared pipeline. $body returns a factory (log_id, cost, latency_ms) => result, so the result carries the log id.
     */
    private function run(array $messages, Closure $body): mixed
    {
        $who = $this->authorize();
        $s = new RunState($this->resolveModel($messages), $this->feature->hasModelOverride() || $this->model_override ? 'custom' : $this->tierFor($messages));
        $t0 = hrtime(true);

        try {
            $make = $body($s);
        } catch (Throwable $e) {
            [$status, $code] = match (true) {
                $e instanceof AiInvalidOutputException => ['invalid_output', $e->reason()],
                $e instanceof AiProviderException => ['error', $e->reason()],
                $e instanceof AiException => ['error', $e->errorCode()],
                default => ['error', 'exception'],
            };
            $this->record($who, $s, $status, $code, $this->elapsed($t0));
            throw $e;
        }

        $ms = $this->elapsed($t0);
        [$cost] = AiPricing::cost($s->model, $s->usage);
        $log_id = $this->record($who, $s, 'ok', null, $ms);

        return $make($log_id ?? 0, $cost, $ms);
    }

    /** @return array{user_id: ?int, event_id: ?int} */
    private function authorize(): array
    {
        if (!config('ai.enabled')) {
            throw new AiNotConfiguredException('AI is switched off', 'ai_disabled');
        }
        if (!$this->feature->enabled()) {
            throw new AiNotConfiguredException('This AI feature is switched off', 'ai_disabled');
        }

        if ($this->system) {
            if (!$this->feature->systemAllowed()) {
                throw new AiAuthorizationException('This feature needs a signed-in user', 'ai_unauthenticated');
            }

            return ['user_id' => $this->user?->id ?? $this->event?->user_id, 'event_id' => $this->event?->id];
        }

        if (!$this->user) {
            throw new AiAuthorizationException('Sign in required', 'ai_unauthenticated');
        }
        if ($this->event) {
            try {
                (new EventService())->assertEventAccess((int) $this->event->id, (int) $this->user->id);
            } catch (Throwable) {
                throw new AiAuthorizationException('You do not have access to this event', 'ai_forbidden');
            }
        }
        app(UsageGuard::class)->assert((int) $this->user->id, $this->feature, $this->event?->id ? (int) $this->event->id : null);

        return ['user_id' => (int) $this->user->id, 'event_id' => $this->event?->id];
    }

    private function tierFor(array $messages): string
    {
        // vision tiers (vision, vision_fast) already see images; any other tier switches to "vision" for an image
        return $this->hasImages($messages) && !str_starts_with($this->feature->tier(), 'vision') && !$this->feature->hasModelOverride() ? 'vision' : $this->feature->tier();
    }

    /** Explicit run override > per-feature env override > tier (images switch to the vision tier). */
    private function resolveModel(array $messages): string
    {
        if ($this->model_override) {
            return $this->model_override;
        }
        if ($this->feature->hasModelOverride()) {
            return $this->feature->model();
        }

        return $this->feature->model($this->tierFor($messages));
    }

    private function hasImages(array $messages): bool
    {
        return (new AiRequest('', $messages))->hasImages();
    }

    private function record(array $who, RunState $s, string $status, ?string $code, int $ms): ?int
    {
        [$cost, $source] = AiPricing::cost($s->model, $s->usage);
        try {
            return AiUsageLog::create([
                'user_id'          => $who['user_id'],
                'event_id'         => $who['event_id'],
                'feature'          => $this->feature->name,
                'tier'             => $s->tier,
                'provider'         => $this->manager->client()->name(),
                'model'            => mb_substr($s->model, 0, 64),
                'input_tokens'     => $s->usage->input_tokens,
                'cached_tokens'    => $s->usage->cached_tokens,
                'output_tokens'    => $s->usage->output_tokens,
                'reasoning_tokens' => $s->usage->reasoning_tokens,
                'cost_usd'         => $cost,
                'cost_source'      => $source,
                'latency_ms'       => $ms,
                'steps'            => min(255, max(1, $s->steps)),
                'status'           => $status,
                'error_code'       => $code ? mb_substr($code, 0, 48) : null,
                'response_id'      => $s->response_id ? mb_substr($s->response_id, 0, 64) : null,
            ])->id;
        } catch (Throwable $e) {
            // Never break the feature because bookkeeping failed (e.g. migration not run yet), but make it loud.
            Log::error('[ai] could not write ai_usage_logs', ['feature' => $this->feature->name, 'error' => get_class($e)]);

            return null;
        }
    }

    private function elapsed(int|float $t0): int
    {
        return (int) round((hrtime(true) - $t0) / 1e6);
    }

    private function unfence(string $text): string
    {
        $text = trim($text);
        if (str_starts_with($text, '```')) {
            $text = preg_replace('/^```[a-zA-Z]*\s*|\s*```$/', '', $text);
        }

        return trim((string) $text);
    }
}
