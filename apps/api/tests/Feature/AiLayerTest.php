<?php

namespace Tests\Feature;

use App\Models\AiUsageLog;
use App\Models\Event;
use App\Models\User;
use App\Services\Ai\Ai;
use App\Services\Ai\Contracts\AiTool;
use App\Services\Ai\Data\AiImage;
use App\Services\Ai\Data\AiMessage;
use App\Services\Ai\Data\AiRequest;
use App\Services\Ai\Data\AiResponse;
use App\Services\Ai\Data\AiUsage;
use App\Services\Ai\Drivers\FakeDriver;
use App\Services\Ai\Exceptions\AiAuthorizationException;
use App\Services\Ai\Exceptions\AiInvalidOutputException;
use App\Services\Ai\Exceptions\AiLimitExceededException;
use App\Services\Ai\Exceptions\AiNotConfiguredException;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Tools\AiToolContext;
use App\Services\Enums\StatusEnum;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\CreatesSeatingHost;
use Tests\TestCase;

/** The AI layer end to end with the FakeDriver: model choice, caps, validation, logging, authorization, tools. */
class AiLayerTest extends TestCase
{
    use DatabaseTransactions;
    use CreatesSeatingHost;

    private FakeDriver $fake;

    private array $schema = [
        'type' => 'object',
        'properties' => ['rules' => ['type' => 'array', 'items' => ['type' => 'string']]],
        'required' => ['rules'],
        'additionalProperties' => false,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeHost('ai');
        $this->fake = Ai::fake();
        RateLimiter::clear('ai:seating_constraints:' . $this->user->id);
    }

    private function msgs(string $user = 'Grandma near the dance floor'): array
    {
        return [AiMessage::system('You turn seating wishes into rules.'), AiMessage::user($user)];
    }

    private function go(?array $schema = null)
    {
        return Ai::feature('seating_constraints')->forUser($this->user)->forEvent($this->event)->json($schema ?? $this->schema, $this->msgs());
    }

    // ───────────── models, results, logging ─────────────

    public function test_json_result_is_validated_logged_and_priced(): void
    {
        $this->fake->push(['rules' => ['near:dance_floor']]);
        $r = $this->go();

        $this->assertSame(['rules' => ['near:dance_floor']], $r->data);
        $this->assertSame('grok-4.20-0309-non-reasoning', $r->model); // fast tier
        $this->assertGreaterThan(0, $r->cost_usd);

        $log = AiUsageLog::findOrFail($r->log_id);
        $this->assertSame([$this->user->id, $this->event->id, 'seating_constraints', 'fast', 'ok'], [$log->user_id, $log->event_id, $log->feature, $log->tier, $log->status]);
        $this->assertSame([120, 30, 'fake', 'estimate'], [$log->input_tokens, $log->output_tokens, $log->provider, $log->cost_source]);
        // the log has no column that could hold a prompt or an answer
        $this->assertEmpty(array_intersect(['prompt', 'messages', 'response', 'content', 'output'], array_keys($log->getAttributes())));

        $req = $this->fake->requests[0];
        $this->assertSame('snapshare:seating_constraints:' . $this->event->id, $req->cache_key);
        $this->assertSame(0.0, $req->temperature);
        $this->assertSame(2000, $req->max_output_tokens);
    }

    public function test_system_messages_always_lead_so_the_prefix_stays_cacheable(): void
    {
        $this->fake->push(['rules' => []]);
        Ai::feature('seating_constraints')->forUser($this->user)->json($this->schema, [AiMessage::user('data'), AiMessage::system('static'), AiMessage::user('more')]);
        $roles = array_map(fn ($m) => $m['role'], $this->fake->requests[0]->input);

        $this->assertSame(['system', 'user', 'user'], $roles);
    }

    public function test_tier_env_and_per_run_model_overrides(): void
    {
        config(['ai.models.fast' => 'fast-x', 'ai.models.reasoning' => 'reason-x']);
        $this->assertSame('fast-x', $this->go()->model);

        config(['ai.features.seating_constraints.tier' => 'reasoning']);
        $this->assertSame('reason-x', $this->go()->model);

        config(['ai.features.seating_constraints.model' => 'pinned-model']); // AI_FEATURE_SEATING_CONSTRAINTS_MODEL
        $this->assertSame('pinned-model', $this->go()->model);

        $r = Ai::feature('seating_constraints')->forUser($this->user)->model('one-off')->json($this->schema, $this->msgs());
        $this->assertSame('one-off', $r->model);
    }

    public function test_images_switch_to_the_vision_model_unless_pinned(): void
    {
        config(['ai.models.vision' => 'vision-x']);
        $png = AiImage::fromBase64(base64_encode('png-bytes'), 'image/png');
        $messages = [AiMessage::system('Read the hall plan.'), AiMessage::userWithImages('tables?', [$png])];

        $r = Ai::feature('seating_constraints')->forUser($this->user)->json($this->schema, $messages);
        $this->assertSame('vision-x', $r->model);
        $this->assertSame('vision', AiUsageLog::find($r->log_id)->tier);

        // the hall-plan feature is vision_fast by config: a vision tier, so it is not switched to "vision"
        config(['ai.models.vision_fast' => 'vision-fast-x']);
        $r = Ai::feature('seating_layout_from_image')->forUser($this->user)->json($this->schema, $messages);
        $this->assertSame('vision-fast-x', $r->model);
        $this->assertSame('vision_fast', AiUsageLog::find($r->log_id)->tier);
    }

    public function test_provider_cost_wins_over_the_estimate(): void
    {
        $this->fake->push(new AiResponse('{"rules":[]}', [], new AiUsage(1000, 500, 100, 0, 0.0123), 'm', 'r1'));
        $r = $this->go();

        $this->assertSame(0.0123, $r->cost_usd);
        $this->assertSame('provider', AiUsageLog::find($r->log_id)->cost_source);
    }

    public function test_unknown_feature_and_kill_switch(): void
    {
        try {
            Ai::feature('nope');
            $this->fail();
        } catch (AiNotConfiguredException $e) {
            $this->assertSame('ai_unknown_feature', $e->errorCode());
        }
        config(['ai.enabled' => false]);
        $this->expectException(AiNotConfiguredException::class);
        $this->go();
    }

    // ───────────── validation ─────────────

    public function test_schema_violation_throws_and_is_logged_without_content(): void
    {
        $this->fake->push(['rules' => 'not-a-list']);
        try {
            $this->go();
            $this->fail('expected AiInvalidOutputException');
        } catch (AiInvalidOutputException $e) {
            $this->assertSame('ai_schema_violation', $e->errorCode());
            $this->assertSame(502, $e->status());
        }
        $log = AiUsageLog::where('user_id', $this->user->id)->latest('id')->first();
        $this->assertSame(['invalid_output', 'schema_violation'], [$log->status, $log->error_code]);
        $this->assertGreaterThan(0, $log->input_tokens); // tokens were spent, so they count towards the caps
    }

    public function test_non_json_and_truncated_answers_are_rejected(): void
    {
        $this->fake->push('sorry, here you go: nope');
        try {
            $this->go();
            $this->fail();
        } catch (AiInvalidOutputException $e) {
            $this->assertSame('ai_invalid_json', $e->errorCode());
        }
        $this->fake->push(new AiResponse('{"rules":[', [], new AiUsage(10, 0, 5), 'm', 'r', true));
        $this->expectExceptionMessage('unusable');
        $this->go();
    }

    public function test_fenced_json_is_accepted(): void
    {
        $this->fake->push("```json\n{\"rules\":[\"a\"]}\n```");
        $this->assertSame(['a'], $this->go()->data['rules']);
    }

    public function test_json_object_mode_without_schema(): void
    {
        $this->fake->push(['anything' => 1]);
        $r = Ai::feature('seating_constraints')->forUser($this->user)->json(null, $this->msgs());

        $this->assertSame(['anything' => 1], $r->data);
        $this->assertTrue($this->fake->requests[0]->json_object);
        $this->assertNull($this->fake->requests[0]->json_schema);
    }

    public function test_provider_failure_is_logged_and_rethrown(): void
    {
        $this->fake->push(new AiProviderException('unavailable', 500));
        try {
            $this->go();
            $this->fail();
        } catch (AiProviderException) {
        }
        $log = AiUsageLog::where('user_id', $this->user->id)->latest('id')->first();
        $this->assertSame(['error', 'unavailable'], [$log->status, $log->error_code]);
    }

    // ───────────── caps ─────────────

    public function test_monthly_call_cap_blocks_before_the_model_is_called(): void
    {
        config(['ai.features.seating_constraints.max_calls_per_month' => 2, 'ai.features.seating_constraints.calls_per_minute' => null]);
        $this->go();
        $this->go();
        $before = count($this->fake->requests);

        try {
            $this->go();
            $this->fail('expected AiLimitExceededException');
        } catch (AiLimitExceededException $e) {
            $this->assertSame(429, $e->status());
            $this->assertSame(['calls', 2, 2], [$e->payload()['limit'], $e->payload()['used'], $e->payload()['cap']]);
            $this->assertNotEmpty($e->payload()['resets_at']);
        }
        $this->assertCount($before, $this->fake->requests);
    }

    public function test_caps_are_per_user_and_per_feature_and_per_month(): void
    {
        config(['ai.features.seating_constraints.max_calls_per_month' => 1, 'ai.features.seating_constraints.calls_per_minute' => null]);
        $this->go();

        // another user is unaffected
        $other = $this->makeUser('aiother');
        Ai::feature('seating_constraints')->forUser($other)->json($this->schema, $this->msgs());
        // another feature of the same user is unaffected
        Ai::feature('task_recommendations')->forUser($this->user)->json($this->schema, $this->msgs());

        // last month's usage does not count
        AiUsageLog::query()->update(['created_at' => now()->subMonth()->startOfMonth()->addDay()]);
        $this->go();
        $this->expectException(AiLimitExceededException::class);
        $this->go();
    }

    public function test_monthly_token_cap_and_global_user_cap(): void
    {
        config(['ai.features.seating_constraints.calls_per_minute' => null, 'ai.features.seating_constraints.max_tokens_per_month' => 200]);
        $this->go(); // 150 tokens
        $this->go(); // now 300 >= 200
        try {
            $this->go();
            $this->fail();
        } catch (AiLimitExceededException $e) {
            $this->assertSame('tokens', $e->payload()['limit']);
        }

        config(['ai.features.seating_constraints.max_tokens_per_month' => null, 'ai.user_monthly_tokens' => 250]);
        try {
            Ai::feature('task_recommendations')->forUser($this->user)->json($this->schema, $this->msgs()); // different feature, same user total
            $this->fail();
        } catch (AiLimitExceededException $e) {
            $this->assertSame('user_tokens', $e->payload()['limit']);
        }
    }

    public function test_per_minute_rate_limit_carries_retry_after(): void
    {
        config(['ai.features.seating_constraints.calls_per_minute' => 2]);
        $this->go();
        $this->go();
        try {
            $this->go();
            $this->fail();
        } catch (AiLimitExceededException $e) {
            $this->assertSame('rate', $e->payload()['limit']);
            $this->assertGreaterThan(0, $e->payload()['retry_after']);
            $this->assertSame((string) $e->payload()['retry_after'], $e->render()->headers->get('Retry-After'));
        }
    }

    public function test_cap_errors_become_a_429_json_response(): void
    {
        Route::get('/api/_ai_cap_probe', fn () => throw new AiLimitExceededException('Monthly AI limit reached', ['limit' => 'calls', 'used' => 5, 'cap' => 5]));
        $this->getJson('/api/_ai_cap_probe')->assertStatus(429)
            ->assertJsonPath('status', false)
            ->assertJsonPath('data.code', 'ai_limit_exceeded')
            ->assertJsonPath('data.cap', 5);
    }

    // ───────────── identity and event access ─────────────

    public function test_a_user_is_required_and_must_have_access_to_the_event(): void
    {
        try {
            Ai::feature('seating_constraints')->json($this->schema, $this->msgs());
            $this->fail();
        } catch (AiAuthorizationException $e) {
            $this->assertSame('ai_unauthenticated', $e->errorCode());
        }

        $stranger = $this->makeUser('aistranger');
        try {
            Ai::feature('seating_constraints')->forUser($stranger)->forEvent($this->event)->json($this->schema, $this->msgs());
            $this->fail();
        } catch (AiAuthorizationException $e) {
            $this->assertSame(403, $e->status());
        }
        $this->assertCount(0, $this->fake->requests, 'the model is never called for an unauthorized user');
        $this->assertSame(0, AiUsageLog::where('user_id', $stranger->id)->count());
    }

    public function test_system_runs_are_only_for_system_features_and_skip_caps(): void
    {
        try {
            Ai::feature('seating_constraints')->asSystem()->forEvent($this->event)->json($this->schema, $this->msgs());
            $this->fail();
        } catch (AiAuthorizationException $e) {
            $this->assertSame('ai_unauthenticated', $e->errorCode());
        }

        config(['ai.features.guest_parser.max_calls_per_month' => 1, 'ai.user_monthly_tokens' => 1]);
        $r1 = Ai::feature('guest_parser')->asSystem()->forEvent($this->event)->json(null, $this->msgs());
        $r2 = Ai::feature('guest_parser')->asSystem()->forEvent($this->event)->json(null, $this->msgs());

        $this->assertSame($this->user->id, AiUsageLog::find($r2->log_id)->user_id, 'attributed to the event owner');
        $this->assertSame(0, $this->fake->requests[0]->retries);
        $this->assertSame($r1->model, $r2->model);
    }

    // ───────────── tools ─────────────

    private function mutatingTool(): AiTool
    {
        return new class extends \App\Services\Ai\Tools\EventTool {
            public int $ran = 0;

            public function name(): string { return 'rename_event'; }
            public function description(): string { return 'Rename the event'; }
            public function parameters(): array { return ['type' => 'object', 'properties' => ['name' => ['type' => 'string', 'maxLength' => 50]], 'required' => ['name'], 'additionalProperties' => false]; }
            public function requiresConfirmation(): bool { return true; }
            public function handle(AiToolContext $ctx, array $args): array { $this->ran++; return ['renamed' => $args['name']]; }
        };
    }

    private function agent(?User $user = null, ?Event $event = null, ?array $tools = null)
    {
        return Ai::feature('assistant')->forUser($user ?? $this->user)->forEvent($event ?? $this->event)
            ->agent([AiMessage::system('You help the host.'), AiMessage::user('How many guests?')], $tools);
    }

    public function test_agent_runs_an_allowlisted_tool_as_the_user_and_feeds_the_result_back(): void
    {
        $this->guest('A', 3, ['status' => 1]);
        $this->guest('B', 2, ['status' => 2]);
        $this->fake->push(['tool' => 'get_event_summary'])->push('You have 3 confirmed.');

        $r = $this->agent();

        $this->assertSame('You have 3 confirmed.', $r->text);
        $this->assertSame([['tool' => 'get_event_summary', 'status' => 'ok']], $r->tool_log);
        $this->assertSame(2, $r->steps);
        $this->assertFalse($r->needsConfirmation());
        $this->assertCount(2, $this->fake->requests);
        $this->assertSame(['get_event_summary', 'get_seating_overview'], array_column($this->fake->requests[0]->tools, 'name'));

        $second = $this->fake->requests[1]->input;
        $out = collect($second)->firstWhere('type', 'function_call_output');
        $this->assertSame(3, json_decode($out['output'], true)['guests']['confirmed']['people']);
        $this->assertSame(1, AiUsageLog::where('user_id', $this->user->id)->where('feature', 'assistant')->count(), 'one log row per run');
        $this->assertSame(2, (int) AiUsageLog::where('feature', 'assistant')->latest('id')->first()->steps);
    }

    public function test_tool_denied_for_someone_elses_event_never_runs_the_handler(): void
    {
        $stranger = $this->makeUser('aistranger2');
        // The runner itself refuses a foreign event...
        try {
            $this->agent($stranger, $this->event);
            $this->fail();
        } catch (AiAuthorizationException) {
        }
        // ...and even if a tool is invoked directly with a mismatching context, authorize() blocks it.
        try {
            Ai::tools()->execute('get_event_summary', [], new AiToolContext($stranger, $this->event, 'assistant'), ['get_event_summary']);
            $this->fail();
        } catch (AiAuthorizationException $e) {
            $this->assertSame('ai_tool_forbidden', $e->errorCode());
        }
        // an admin may (same rule as the REST API)
        $admin = $this->makeUser('aiadmin');
        $admin->role_id = \App\Services\Enums\RoleEnum::ADMIN_ID;
        $admin->save();
        $this->assertArrayHasKey('guests', Ai::tools()->execute('get_event_summary', [], new AiToolContext($admin, $this->event, 'assistant'), ['get_event_summary']));
    }

    public function test_tools_without_an_event_in_scope_are_denied_and_the_model_is_told(): void
    {
        $this->fake->push(['tool' => 'get_event_summary'])->push('I cannot see an event.');
        $r = Ai::feature('assistant')->forUser($this->user)->agent([AiMessage::user('hi')]);

        $this->assertSame([['tool' => 'get_event_summary', 'status' => 'denied']], $r->tool_log);
        $out = collect($this->fake->requests[1]->input)->firstWhere('type', 'function_call_output');
        $this->assertSame(['error' => 'not_allowed'], json_decode($out['output'], true));
    }

    public function test_a_tool_that_is_not_on_the_feature_allowlist_is_never_advertised_or_run(): void
    {
        $tool = $this->mutatingTool();
        Ai::tools()->register($tool); // registered, but not on the assistant allowlist
        $this->fake->push(['tool' => 'rename_event', 'args' => ['name' => 'x']])->push('done');
        $r = $this->agent();

        $this->assertNotContains('rename_event', array_column($this->fake->requests[0]->tools, 'name'));
        $this->assertSame([['tool' => 'rename_event', 'status' => 'denied']], $r->tool_log);
        $this->assertSame(0, $tool->ran);
    }

    public function test_the_caller_can_narrow_the_tools_but_never_widen_them(): void
    {
        $this->fake->push('ok');
        $this->agent(null, null, ['get_seating_overview', 'rename_event']);

        $this->assertSame(['get_seating_overview'], array_column($this->fake->requests[0]->tools, 'name'));
    }

    public function test_mutating_tools_stop_the_loop_as_pending_confirmation_and_do_not_run(): void
    {
        $tool = $this->mutatingTool();
        Ai::tools()->register($tool);
        config(['ai.features.assistant.tools' => ['get_event_summary', 'rename_event']]);
        $this->fake->push(['tool' => 'rename_event', 'args' => ['name' => 'New name']]);

        $r = $this->agent();

        $this->assertTrue($r->needsConfirmation());
        $this->assertSame('rename_event', $r->pending[0]['tool']);
        $this->assertSame(['name' => 'New name'], $r->pending[0]['arguments']);
        $this->assertSame([['tool' => 'rename_event', 'status' => 'pending_confirmation']], $r->tool_log);
        $this->assertSame(0, $tool->ran);
        $this->assertCount(1, $this->fake->requests);

        // execute() itself refuses an unconfirmed mutating call, so there is no path around the gate
        $ctx = new AiToolContext($this->user, $this->event, 'assistant');
        try {
            Ai::tools()->execute('rename_event', ['name' => 'x'], $ctx, ['rename_event']);
            $this->fail();
        } catch (\App\Services\Ai\Exceptions\AiException $e) {
            $this->assertSame([409, 'ai_confirmation_required'], [$e->status(), $e->errorCode()]);
        }
        $this->assertSame(0, $tool->ran);

        // after the user confirms, the application runs exactly that call
        $this->assertSame(['renamed' => 'New name'], Ai::tools()->execute('rename_event', ['name' => 'New name'], $ctx, ['rename_event'], confirmed: true));
        $this->assertSame(1, $tool->ran);
    }

    public function test_a_mutating_tool_is_not_even_offered_for_confirmation_when_the_user_may_not_use_it(): void
    {
        Ai::tools()->register($this->mutatingTool());
        config(['ai.features.assistant.tools' => ['rename_event']]);
        // no event in scope -> authorize() fails -> denied, not pending
        $this->fake->push(['tool' => 'rename_event', 'args' => ['name' => 'x']])->push('no');
        $r = Ai::feature('assistant')->forUser($this->user)->agent([AiMessage::user('rename')]);

        $this->assertFalse($r->needsConfirmation());
        $this->assertSame('denied', $r->tool_log[0]['status']);
    }

    public function test_invalid_tool_arguments_are_rejected_without_running_the_tool(): void
    {
        $tool = $this->mutatingTool();
        Ai::tools()->register($tool);
        config(['ai.features.assistant.tools' => ['rename_event']]);
        $this->fake->push(['tool' => 'rename_event', 'args' => ['name' => str_repeat('x', 80), 'extra' => 1]])->push('ok');

        $r = $this->agent();

        $this->assertSame('invalid_arguments', $r->tool_log[0]['status']);
        $this->assertFalse($r->needsConfirmation());
        $this->assertSame(0, $tool->ran);
    }

    public function test_agent_stops_after_max_steps(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->fake->push(['tool' => 'get_event_summary']);
        }
        try {
            Ai::feature('assistant')->forUser($this->user)->forEvent($this->event)->agent([AiMessage::user('loop')], null, 3);
            $this->fail();
        } catch (AiInvalidOutputException $e) {
            $this->assertSame('ai_max_steps', $e->errorCode());
        }
        $this->assertCount(3, $this->fake->requests);
    }

    public function test_oversized_tool_results_are_replaced_by_an_error(): void
    {
        config(['ai.agent.tool_output_max_chars' => 10]);
        $this->fake->push(['tool' => 'get_event_summary'])->push('ok');
        $r = $this->agent();

        $this->assertSame('error', $r->tool_log[0]['status']);
        $out = collect($this->fake->requests[1]->input)->firstWhere('type', 'function_call_output');
        $this->assertSame(['error' => 'result_too_large'], json_decode($out['output'], true));
    }

    public function test_fake_driver_defaults_to_a_valid_stub_for_a_schema(): void
    {
        $r = $this->go(['type' => 'object', 'properties' => ['n' => ['type' => 'integer', 'minimum' => 3], 'tags' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1]], 'required' => ['n', 'tags']]);

        $this->assertSame(['n' => 3, 'tags' => ['']], $r->data);
    }

    public function test_the_api_key_is_never_part_of_any_response_or_log_row(): void
    {
        config(['ai.provider' => 'xai', 'ai.xai.api_key' => 'xai-SECRET-KEY']);
        Ai::useClient(null);
        \Illuminate\Support\Facades\Http::fake(['api.x.ai/*' => \Illuminate\Support\Facades\Http::response(['error' => 'xai-SECRET-KEY rejected'], 401)]);
        try {
            $this->go();
            $this->fail();
        } catch (AiProviderException $e) {
            $this->assertStringNotContainsString('SECRET', $e->getMessage() . json_encode($e->payload()) . json_encode($e->render()->getData()));
        }
        $this->assertStringNotContainsString('SECRET', json_encode(AiUsageLog::all()->toArray()));
    }
}
