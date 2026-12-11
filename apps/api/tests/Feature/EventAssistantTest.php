<?php

namespace Tests\Feature;

use App\Models\AiUsageLog;
use App\Models\Event;
use App\Models\EventAssistantAction;
use App\Models\EventAssistantMessage;
use App\Models\EventAssistantThread;
use App\Models\EventBudget;
use App\Models\EventBudgetExpense;
use App\Models\EventGuest;
use App\Models\EventTask;
use App\Models\EventVendor;
use App\Models\SeatingPlan;
use App\Models\SeatingTable;
use App\Models\Vendor;
use App\Models\User;
use App\Services\Ai\Ai;
use App\Services\Ai\Drivers\FakeDriver;
use App\Services\Ai\Support\AiPlanResolver;
use App\Services\Assistant\AssistantService;
use App\Services\Assistant\EventSnapshot;
use App\Services\Assistant\InsightEngine;
use App\Services\Enums\StatusEnum;
use App\Services\Vendors\VendorWriter;
use Database\Seeders\VendorCategorySeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesSeatingHost;
use Tests\TestCase;

/** Event AI assistant: access, snapshot / insights, threads, fast path vs model turns, action cards, per-plan quotas. */
class EventAssistantTest extends TestCase
{
    use DatabaseTransactions;
    use CreatesSeatingHost;

    private FakeDriver $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeHost('asst');
        $this->event->event_type = 'wedding';
        $this->event->starts_at = now()->addDays(41)->setTime(19, 0)->toDateTimeString();
        $this->event->save();
        $this->fake = Ai::fake();
        RateLimiter::clear('ai:event_assistant:' . $this->user->id);
        Cache::flush();
    }

    // ───────────── helpers ─────────────

    private function newThread(?User $as = null, ?Event $event = null): int
    {
        $event ??= $this->event;

        return (int) $this->actingAs($as ?? $this->user, 'api')
            ->postJson("/api/events/{$event->id}/assistant/threads", ['page' => 'guests'])
            ->assertCreated()->json('data.thread.id');
    }

    private function say(int $thread, string $text, array $extra = [])
    {
        return $this->api('POST', "/assistant/threads/{$thread}/messages", array_merge(['text' => $text, 'page' => 'guests'], $extra));
    }

    private function otherEvent(User $owner): Event
    {
        $e = new Event();
        $e->user_id = $owner->id;
        $e->path = 'asst-other-' . Str::lower(Str::random(8));
        $e->name = 'Other';
        $e->event_type = 'wedding';
        $e->status = StatusEnum::ACTIVE;
        $e->save();

        return $e;
    }

    private function logCalls(int $n, ?string $at = null): void
    {
        for ($i = 0; $i < $n; $i++) {
            AiUsageLog::create([
                'user_id' => $this->user->id, 'event_id' => $this->event->id, 'feature' => 'event_assistant', 'provider' => 'fake', 'model' => 'fake',
                'status' => 'ok', 'input_tokens' => 10, 'output_tokens' => 5, 'cost_usd' => 0, 'created_at' => $at ?? now(),
            ]);
        }
    }

    private function paidOrder(int $subscription = 2, int $status = StatusEnum::ACTIVE): void
    {
        $id = DB::table('orders')->insertGetId([
            'user_id' => $this->user->id, 'subscription_id' => $subscription, 'order_number' => (string) random_int(10000000, 99999999),
            'status' => $status, 'price' => 200, 'created_at' => now(), 'updated_at' => now(), 'paid_at' => now(),
        ]);
        $this->event->order_id = $id;
        $this->event->save();
    }

    private function weddingData(): void
    {
        $this->guest('ישראל ישראלי', 2, ['status' => 1, 'phone' => '0501234567']);
        $this->guest('דנה כהן', 3, ['status' => 0]);
        $this->guest('משפחת לוי', 4, ['status' => 0]);
        $this->guest('אבי מזרחי', 1, ['status' => 2]);
        $this->guest('רותי', 2, ['status' => 3]);
    }

    // ───────────── access ─────────────

    public function test_every_route_needs_a_signed_in_user(): void
    {
        $this->getJson("/api/events/{$this->event->id}/assistant/bootstrap")->assertUnauthorized();
        $this->postJson("/api/events/{$this->event->id}/assistant/threads")->assertUnauthorized();
    }

    public function test_another_host_can_not_read_or_act_on_this_events_assistant(): void
    {
        $this->weddingData();
        $thread = $this->newThread();
        $this->say($thread, 'נסח לי תזכורת לאורחים שעוד לא אישרו הגעה')->assertOk();
        $actionId = EventAssistantAction::where('event_id', $this->event->id)->value('id');

        $stranger = $this->makeUser('asst-stranger');
        $own = $this->otherEvent($stranger);
        $base = "/api/events/{$this->event->id}/assistant";

        // the event itself: 404, never "forbidden" (does not confirm the id exists)
        $this->actingAs($stranger, 'api')->getJson("$base/bootstrap")->assertNotFound();
        $this->actingAs($stranger, 'api')->getJson("$base/threads/$thread")->assertNotFound();
        $this->actingAs($stranger, 'api')->postJson("$base/threads/$thread/messages", ['text' => 'כמה אישרו?'])->assertNotFound();
        $this->actingAs($stranger, 'api')->postJson("$base/actions/$actionId/confirm")->assertNotFound();
        $this->actingAs($stranger, 'api')->postJson("$base/insights/rsvp_pending/dismiss")->assertNotFound();

        // through the stranger's OWN event: the foreign thread / action are still invisible
        $ownBase = "/api/events/{$own->id}/assistant";
        $this->actingAs($stranger, 'api')->getJson("$ownBase/threads/$thread")->assertNotFound();
        $this->actingAs($stranger, 'api')->patchJson("$ownBase/threads/$thread", ['title' => 'x'])->assertNotFound();
        $this->actingAs($stranger, 'api')->deleteJson("$ownBase/threads/$thread")->assertNotFound();
        $this->actingAs($stranger, 'api')->postJson("$ownBase/actions/$actionId/confirm")->assertNotFound();
        $this->actingAs($stranger, 'api')->postJson("$ownBase/actions/$actionId/reject")->assertNotFound();
        $this->assertSame([], $this->actingAs($stranger, 'api')->getJson("$ownBase/threads")->assertOk()->json('data.threads'));

        $this->assertSame(EventAssistantAction::STATE_PENDING, EventAssistantAction::find($actionId)->state);
        $this->assertNotNull(EventAssistantThread::find($thread));
    }

    public function test_the_model_never_receives_the_event_id_guest_names_or_phones(): void
    {
        $this->weddingData();
        $this->fake->push('יש לכם 2 אנשים שאישרו.');
        $thread = $this->newThread();

        $r = $this->say($thread, 'תן לי סיכום קצר של ההכנות עד עכשיו בבקשה')->assertOk();

        $this->assertCount(1, $this->fake->requests);
        $req = $this->fake->requests[0];
        $json = json_encode($req->input, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('event_id', $json);
        $this->assertStringNotContainsString('"id":' . $this->event->id, $json);
        $this->assertStringNotContainsString($this->event->path, $json);
        $this->assertStringNotContainsString('ישראל ישראלי', $json);
        $this->assertStringNotContainsString('0501234567', $json);
        $this->assertStringNotContainsString('501234567', $json);
        // no tool takes an event id either: the event always comes from the server-side context
        foreach ($req->tools as $tool) {
            $this->assertArrayNotHasKey('event_id', (array) ($tool['parameters']['properties'] ?? []));
        }
        $this->assertSame('event_assistant', $req->feature);
        $this->assertFalse($r->json('data.messages.1.free'));
        $this->assertSame(1, AiUsageLog::where('user_id', $this->user->id)->where('feature', 'event_assistant')->count());
    }

    public function test_disabled_assistant_answers_503(): void
    {
        config(['ai.features.event_assistant.enabled' => false]);
        $this->api('GET', '/assistant/bootstrap')->assertStatus(503)->assertJsonPath('data.code', 'assistant_disabled');
    }

    // ───────────── snapshot + insights ─────────────

    public function test_snapshot_counts_without_any_personal_data(): void
    {
        $this->weddingData();
        $s = (new EventSnapshot())->build($this->event->fresh());

        $this->assertSame(41, $s['event']['days_left']);
        $this->assertSame(['invitations' => 1, 'people' => 2], $s['guests']['confirmed']);
        $this->assertSame(['invitations' => 2, 'people' => 7], $s['guests']['pending']);
        $this->assertSame(5, $s['guests']['invitations']);
        $this->assertSame(4, $s['guests']['without_phone']);
        $json = json_encode($s, JSON_UNESCAPED_UNICODE);
        foreach (['ישראל ישראלי', 'דנה כהן', 'משפחת לוי', '0501234567', $this->event->path] as $pii) {
            $this->assertStringNotContainsString($pii, $json);
        }
        $this->assertLessThan(2400, strlen($json), 'snapshot stays small (~500 tokens)');
    }

    public function test_insight_rules_and_dismiss_until_numbers_change(): void
    {
        $this->weddingData();
        $budget = EventBudget::create(['event_id' => $this->event->id, 'total' => 10000, 'currency' => 'ILS']);
        EventBudgetExpense::create(['budget_id' => $budget->id, 'title' => 'צילום', 'mode' => 'fixed', 'status' => 'quoted', 'planned' => 5000, 'quote' => 6500, 'reserve' => false, 'scale' => false, 'sort' => 0]);
        $plan = SeatingPlan::create(['event_id' => $this->event->id, 'revision' => 1]);
        SeatingTable::create(['plan_id' => $plan->id, 'label' => '1', 'shape' => 'round', 'seats' => 2, 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'rot' => 0, 'sort_order' => 1]);
        EventTask::create(['event_id' => $this->event->id, 'title' => 'לסגור דיג׳יי', 'category' => 'music', 'status' => 'todo', 'priority' => 'medium', 'due_date' => now()->subDays(3)->toDateString(), 'source' => 'manual']);

        $keys = array_column((new InsightEngine())->forEvent($this->event->fresh(), 'budget', 20), 'key');
        foreach (['rsvp_pending', 'budget_overrun', 'seats_missing', 'tasks_overdue', 'vendor_missing', 'budget_unallocated', 'phones_missing'] as $k) {
            $this->assertContains($k, $keys);
        }
        $this->assertNotContains('no_budget', $keys);
        $this->assertNotContains('no_guests', $keys);

        $boot = $this->api('GET', '/assistant/bootstrap?page=budget')->assertOk();
        $this->assertCount(4, $boot->json('data.insights'));
        $this->assertSame('free', $boot->json('data.quota.tier'));
        $this->assertSame(25, $boot->json('data.quota.limit_day'));
        $this->assertSame(150, $boot->json('data.quota.limit_month'));
        $overrun = collect((new InsightEngine())->forEvent($this->event->fresh(), null, 20))->firstWhere('key', 'budget_overrun');
        $this->assertSame('צילום חורג ב-1,500 ₪', $overrun['title']);

        $this->api('POST', '/assistant/insights/budget_overrun/dismiss')->assertOk();
        $this->assertNotContains('budget_overrun', array_column((new InsightEngine())->forEvent($this->event->fresh(), null, 20), 'key'));

        // the numbers change -> the card comes back
        EventBudgetExpense::where('budget_id', $budget->id)->update(['quote' => 8000]);
        Cache::flush();
        $back = collect((new InsightEngine())->forEvent($this->event->fresh(), null, 20))->firstWhere('key', 'budget_overrun');
        $this->assertNotNull($back);
        $this->assertSame('צילום חורג ב-3,000 ₪', $back['title']);
    }

    public function test_empty_event_gets_the_getting_started_insights(): void
    {
        $keys = array_column((new InsightEngine())->forEvent($this->event, null, 20), 'key');
        $this->assertContains('no_guests', $keys);
        $this->assertContains('no_budget', $keys);
        $this->assertNotContains('rsvp_pending', $keys);
    }

    // ───────────── threads ─────────────

    public function test_thread_crud_search_and_bootstrap_strip(): void
    {
        $t1 = $this->newThread();
        $t2 = $this->newThread();
        // empty threads are not listed (a refresh opens a fresh one every time)
        $this->assertSame([], $this->api('GET', '/assistant/threads')->json('data.threads'));

        $this->say($t1, 'כמה אישרו הגעה?')->assertOk();
        $this->say($t2, 'כמה ימים נשארו?')->assertOk();

        $list = $this->api('GET', '/assistant/threads')->assertOk()->json('data.threads');
        $this->assertSame([$t2, $t1], array_column($list, 'id'));
        $this->assertSame('כמה אישרו הגעה?', $list[1]['title']);
        $this->assertSame(2, $list[1]['message_count']);

        $this->assertSame([$t2], array_column($this->api('GET', '/assistant/threads?q=' . urlencode('ימים'))->json('data.threads'), 'id'));
        $this->assertSame([$t1], array_column($this->api('GET', '/assistant/threads?q=' . urlencode('אישרו'))->json('data.threads'), 'id'));

        $this->api('PATCH', "/assistant/threads/$t1", ['title' => 'אישורי הגעה'])->assertOk()->assertJsonPath('data.thread.title', 'אישורי הגעה');
        $show = $this->api('GET', "/assistant/threads/$t1")->assertOk();
        $this->assertSame(['user', 'assistant'], array_column($show->json('data.messages'), 'role'));

        $boot = $this->api('GET', '/assistant/bootstrap?page=overview')->assertOk();
        $this->assertSame([$t2, $t1], array_column($boot->json('data.threads'), 'id'));
        $this->assertNotEmpty($boot->json('data.suggestions'));

        $this->api('DELETE', "/assistant/threads/$t1")->assertOk();
        $this->api('GET', "/assistant/threads/$t1")->assertNotFound();
        $this->assertSame([$t2], array_column($this->api('GET', '/assistant/threads')->json('data.threads'), 'id'));
    }

    public function test_prune_deletes_threads_past_retention(): void
    {
        $old = EventAssistantThread::create(['event_id' => $this->event->id, 'user_id' => $this->user->id, 'last_message_at' => now()->subDays(91), 'message_count' => 2]);
        $fresh = EventAssistantThread::create(['event_id' => $this->event->id, 'user_id' => $this->user->id, 'last_message_at' => now()->subDays(5), 'message_count' => 2]);
        AssistantService::prune();
        $this->assertNull(EventAssistantThread::withTrashed()->find($old->id));
        $this->assertNotNull(EventAssistantThread::find($fresh->id));
    }

    // ───────────── fast path ─────────────

    public function test_numeric_questions_are_answered_deterministically_for_free(): void
    {
        $this->weddingData();
        $thread = $this->newThread();

        $r = $this->say($thread, 'כמה אישרו הגעה?')->assertOk();
        $reply = $r->json('data.messages.1');
        $this->assertTrue($reply['free']);
        $this->assertStringContainsString('1 אישרו הגעה (2 אנשים)', $reply['content']);
        $this->assertStringContainsString('2 עוד לא ענו (7 אנשים)', $reply['content']);
        $this->assertSame('stats', $reply['blocks'][0]['type']);

        $this->assertStringContainsString('נשארו 41 ימים', $this->say($thread, 'כמה ימים נשארו עד החתונה?')->json('data.messages.1.content'));
        $this->assertStringContainsString('עוד לא הגדרתם תקציב', $this->say($thread, 'כמה נשאר בתקציב?')->json('data.messages.1.content'));
        $this->assertStringContainsString('אין משימות', $this->say($thread, 'משימות באיחור')->json('data.messages.1.content'));

        $this->assertCount(0, $this->fake->requests, 'no model call');
        $this->assertSame(0, AiUsageLog::where('user_id', $this->user->id)->where('feature', 'event_assistant')->count(), 'nothing counted against the quota');
        $this->assertSame(0, $r->json('data.quota.used_today'));
    }

    public function test_seating_question_proposes_the_auto_tables_card(): void
    {
        $this->weddingData();
        $plan = SeatingPlan::create(['event_id' => $this->event->id, 'revision' => 1]);
        SeatingTable::create(['plan_id' => $plan->id, 'label' => '1', 'shape' => 'round', 'seats' => 2, 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'rot' => 0, 'sort_order' => 1]);
        $thread = $this->newThread();

        $reply = $this->say($thread, 'כמה שולחנות חסרים?')->assertOk()->json('data.messages.1');
        $this->assertStringContainsString('חסרים 2 מקומות', $reply['content']);
        $card = collect($reply['blocks'])->firstWhere('type', 'action');
        $this->assertSame('open_seating_autotables', $card['kind']);

        $res = $this->api('POST', "/assistant/actions/{$card['action_id']}/confirm")->assertOk();
        $this->assertSame('/event/seating?autotables=1', $res->json('data.result.navigate'));
        $this->assertSame(1, SeatingTable::where('plan_id', $plan->id)->count(), 'the card itself adds nothing');
    }

    // ───────────── model turns + action cards ─────────────

    public function test_add_guest_card_creates_the_guest_exactly_once_with_the_hosts_edits(): void
    {
        $this->fake->push(['tool' => 'add_guest', 'args' => ['full_name' => 'משפחת כהן', 'party_size' => 4, 'side' => 'groom']])
;
        $thread = $this->newThread();

        $reply = $this->say($thread, 'תוסיף את משפחת כהן, ארבעה אנשים מצד החתן')->assertOk()->json('data.messages.1');
        $card = collect($reply['blocks'])->firstWhere('type', 'action');
        $this->assertSame('add_guest', $card['kind']);
        $this->assertSame('pending', $card['state']);
        $this->assertSame(['full_name', 'party_size', 'side', 'status'], $card['editable']);
        $this->assertSame(0, EventGuest::where('event_id', $this->event->id)->count(), 'nothing is created before the host confirms');
        $this->assertCount(1, $this->fake->requests, 'the loop stops at the pending write');

        $url = "/assistant/actions/{$card['action_id']}/confirm";
        $first = $this->api('POST', $url, ['edits' => ['party_size' => 5, 'event_id' => 999999]])->assertOk();
        $this->assertSame('done', $first->json('data.action.state'));
        $this->assertSame('guests', $first->json('data.result.resource'));
        $this->assertSame(5, $first->json('data.result.guest.party_size'));
        $this->assertFalse($first->json('data.already'));

        $again = $this->api('POST', $url)->assertOk();
        $this->assertTrue($again->json('data.already'));
        $this->assertSame(['משפחת כהן'], EventGuest::where('event_id', $this->event->id)->pluck('full_name')->all());
        $this->api('POST', "/assistant/actions/{$card['action_id']}/reject")->assertStatus(409);

        // the card renders as done when the thread is reopened
        $msgs = $this->api('GET', "/assistant/threads/$thread")->json('data.messages');
        $this->assertSame('done', collect($msgs[1]['blocks'])->firstWhere('type', 'action')['state']);
    }

    public function test_task_budget_and_vendor_cards_write_through_the_existing_services(): void
    {
        $this->seed(VendorCategorySeeder::class);
        Vendor::query()->update(['status' => Vendor::STATUS_DRAFT]);
        $vendor = (new VendorWriter())->save(null, [
            'name' => 'סטודיו אור', 'category' => 'photo', 'city' => 'כפר סבא', 'price_from' => 9000,
            'areas' => ['sharon'], 'event_types' => ['wedding'], 'styles' => ['romantic'],
        ], ['status' => Vendor::STATUS_ACTIVE, 'rating_avg' => 4.9, 'rating_count' => 50, 'response_hours' => 2, 'is_demo' => true]);

        $this->fake->push(['tool' => 'add_task', 'args' => ['title' => 'לסגור צלם', 'due_date' => now()->addDays(10)->toDateString(), 'category' => 'media']])
            ->push(['tool' => 'add_budget_item', 'args' => ['title' => 'עיצוב', 'amount' => 3000]])
            ->push(['tool' => 'save_vendor', 'args' => ['vendor_id' => $vendor->id]]);
        $thread = $this->newThread();

        $cards = [];
        foreach (['תוסיף משימה לסגור צלם', 'תוסיף לתקציב 3000 לעיצוב', 'תשמור לי את סטודיו אור'] as $q) {
            $cards[] = collect($this->say($thread, $q)->assertOk()->json('data.messages.1.blocks'))->firstWhere('type', 'action');
        }
        $this->assertSame(['add_task', 'add_budget_item', 'save_vendor'], array_column($cards, 'kind'));
        $this->assertSame('לשמור את סטודיו אור לספקים שלכם?', $cards[2]['title']);
        $this->assertSame(0, EventTask::where('event_id', $this->event->id)->count());

        foreach ($cards as $c) {
            $this->api('POST', "/assistant/actions/{$c['action_id']}/confirm")->assertOk()->assertJsonPath('data.action.state', 'done');
        }
        $task = EventTask::where('event_id', $this->event->id)->first();
        $this->assertSame('לסגור צלם', $task->title);
        $this->assertSame(EventTask::SOURCE_AI, $task->source);
        $this->assertSame(now()->addDays(10)->toDateString(), (string) $task->pinned_due_date?->toDateString() ?: (string) $task->pinned_due_date);
        $budget = EventBudget::where('event_id', $this->event->id)->first();
        $this->assertSame(3000, (int) EventBudgetExpense::where('budget_id', $budget->id)->where('title', 'עיצוב')->value('planned'));
        $this->assertSame(EventVendor::STATUS_SAVED, EventVendor::where('event_id', $this->event->id)->where('vendor_id', $vendor->id)->value('status'));
    }

    public function test_message_draft_card_never_sends_anything(): void
    {
        $this->weddingData();
        $before = $this->messagingRows();
        $thread = $this->newThread();
        $reply = $this->say($thread, 'נסח לי תזכורת לאורחים שעוד לא אישרו הגעה')->assertOk()->json('data.messages.1');
        $this->assertTrue($reply['free'], 'the reminder template is deterministic');
        $card = collect($reply['blocks'])->firstWhere('type', 'action');
        $this->assertSame('draft_guest_message', $card['kind']);
        $text = collect($card['fields'])->firstWhere('key', 'text')['value'];
        $this->assertStringContainsString('{{first_name}}', $text);
        $this->assertStringContainsString('{{rsvp_link}}', $text);

        $res = $this->api('POST', "/assistant/actions/{$card['action_id']}/confirm", ['edits' => ['text' => 'היי {{first_name}}, מחכים לתשובה: {{rsvp_link}}', 'audience' => 'coming']])->assertOk();
        $this->assertFalse($res->json('data.result.sent'));
        $this->assertSame(['key' => 'custom_manual', 'audience' => 'coming', 'text' => 'היי {{first_name}}, מחכים לתשובה: {{rsvp_link}}'], $res->json('data.result.handoff'));
        $this->assertSame($before, $this->messagingRows(), 'no send, campaign or queued message was created');
    }

    private function messagingRows(): array
    {
        $out = [];
        foreach (['whatsapp_messages', 'whatsapp_sends', 'whatsapp_send_recipients', 'whatsapp_campaigns', 'whatsapp_campaign_guests'] as $t) {
            $out[$t] = DB::table($t)->count();
        }

        return $out;
    }

    public function test_rejected_cards_stay_rejected_and_invalid_edits_keep_the_card_pending(): void
    {
        $this->fake->push(['tool' => 'add_guest', 'args' => ['full_name' => 'אורח א']])
            ->push(['tool' => 'add_guest', 'args' => ['full_name' => 'אורח ב']]);
        $thread = $this->newThread();
        $a = collect($this->say($thread, 'תוסיף את אורח א')->json('data.messages.1.blocks'))->firstWhere('type', 'action');
        $b = collect($this->say($thread, 'תוסיף את אורח ב')->json('data.messages.1.blocks'))->firstWhere('type', 'action');

        $this->api('POST', "/assistant/actions/{$a['action_id']}/reject")->assertOk()->assertJsonPath('data.action.state', 'rejected');
        $this->api('POST', "/assistant/actions/{$a['action_id']}/reject")->assertOk();
        $this->api('POST', "/assistant/actions/{$a['action_id']}/confirm")->assertStatus(409);

        $this->api('POST', "/assistant/actions/{$b['action_id']}/confirm", ['edits' => ['party_size' => 99]])->assertStatus(422);
        $this->assertSame('pending', EventAssistantAction::find($b['action_id'])->state);
        $this->api('POST', "/assistant/actions/{$b['action_id']}/confirm", ['edits' => ['party_size' => 2]])->assertOk();
        $this->assertSame(['אורח ב'], EventGuest::where('event_id', $this->event->id)->pluck('full_name')->all());
    }

    public function test_vendor_search_tool_results_render_as_cards(): void
    {
        $this->seed(VendorCategorySeeder::class);
        Vendor::query()->update(['status' => Vendor::STATUS_DRAFT]);
        (new VendorWriter())->save(null, [
            'name' => 'DJ גל', 'category' => 'dj', 'city' => 'רעננה', 'price_from' => 5000,
            'areas' => ['sharon'], 'event_types' => ['wedding'], 'styles' => ['fun'],
        ], ['status' => Vendor::STATUS_ACTIVE, 'rating_avg' => 4.7, 'rating_count' => 20, 'response_hours' => 3, 'is_demo' => true]);
        $this->fake->push(['tool' => 'search_vendors', 'args' => ['query' => 'דיג׳יי בשרון']])->push('מצאתי דיג׳יי אחד מתאים.');
        $thread = $this->newThread();

        $reply = $this->say($thread, 'אני צריך עזרה לבחור מישהו שיעשה מוזיקה מקפיצה בחתונה')->assertOk()->json('data.messages.1');
        $vendors = collect($reply['blocks'])->firstWhere('type', 'vendors');
        $this->assertSame(['DJ גל'], array_column($vendors['items'], 'name'));
        $this->assertContains('ספקים', collect($reply['blocks'])->firstWhere('type', 'sources')['items']);

        // the deterministic "find me ..." path returns the same cards with no model call
        $n = count($this->fake->requests);
        $fast = $this->say($thread, 'מצא לי דיג׳יי')->assertOk()->json('data.messages.1');
        $this->assertTrue($fast['free']);
        $this->assertSame(['DJ גל'], array_column(collect($fast['blocks'])->firstWhere('type', 'vendors')['items'], 'name'));
        $this->assertCount($n, $this->fake->requests);
    }

    public function test_rolling_window_and_summary_bound_the_prompt(): void
    {
        config(['assistant.window_turns' => 3]);
        $thread = $this->newThread();
        for ($i = 1; $i <= 10; $i++) {
            EventAssistantMessage::create(['thread_id' => $thread, 'role' => 'user', 'content' => "שאלה מספר $i"]);
            EventAssistantMessage::create(['thread_id' => $thread, 'role' => 'assistant', 'content' => "תשובה $i"]);
        }
        $this->fake->push('בסדר.');
        $this->say($thread, 'ומה לגבי השמלה שלי?')->assertOk();

        $input = $this->fake->requests[0]->input;
        $history = array_values(array_filter($input, fn ($m) => in_array($m['role'] ?? '', ['user', 'assistant'], true)));
        $this->assertCount(7, $history, '3 turns + the new message');
        $this->assertSame('ומה לגבי השמלה שלי?', end($history)['content']);
        $systems = implode("\n", array_column(array_filter($input, fn ($m) => ($m['role'] ?? '') === 'system'), 'content'));
        $this->assertStringContainsString('שאלה מספר 1', $systems, 'older turns survive as a summary');
        $this->assertStringNotContainsString('תשובה 1;', $systems);
        $this->assertNotNull(EventAssistantThread::find($thread)->summary_upto_message_id);
    }

    public function test_the_same_client_message_id_is_answered_once(): void
    {
        $this->fake->push('תשובה אחת.')->push('תשובה שנייה.');
        $thread = $this->newThread();
        $a = $this->say($thread, 'ספר לי משהו נחמד על התכנון', ['client_msg_id' => 'c-1'])->assertOk();
        $b = $this->say($thread, 'ספר לי משהו נחמד על התכנון', ['client_msg_id' => 'c-1'])->assertOk();

        $this->assertSame($a->json('data.messages.1.id'), $b->json('data.messages.1.id'));
        $this->assertCount(1, $this->fake->requests);
        $this->assertSame(2, EventAssistantMessage::where('thread_id', $thread)->count());
    }

    public function test_a_failed_model_call_leaves_nothing_half_done(): void
    {
        $this->fake->push(new \App\Services\Ai\Exceptions\AiProviderException('down', 502, 'ai_provider_error'));
        $thread = $this->newThread();
        $this->say($thread, 'שאלה פתוחה כלשהי על האירוע שלנו')->assertStatus(502)->assertJsonPath('data.code', 'assistant_unavailable');
        $this->assertSame(0, EventAssistantMessage::where('thread_id', $thread)->count());
    }

    public function test_system_prompt_introduces_lior_the_event_producer_in_feminine_hebrew(): void
    {
        $this->fake->push('בטח.');
        $thread = $this->newThread();
        $this->say($thread, 'מי את ומה את יכולה לעשות בשבילי?')->assertOk();

        $input = $this->fake->requests[0]->input;
        $system = implode("\n", array_column(array_filter($input, fn ($m) => ($m['role'] ?? '') === 'system'), 'content'));
        $this->assertStringContainsString('ליאור', $system);
        $this->assertStringContainsString('מפיקת האירוע', $system);
        $this->assertStringContainsString('feminine form', $system);
        $this->assertStringNotContainsString('עוזר האירוע', $system);
    }

    public function test_disabled_message_names_lior(): void
    {
        config(['ai.features.event_assistant.enabled' => false]);
        $this->api('GET', '/assistant/bootstrap')->assertStatus(503)->assertJsonPath('message', 'ליאור, מפיקת האירוע, כבויה כרגע');
    }

    // ───────────── quotas ─────────────

    public function test_free_plan_daily_cap_blocks_the_model_but_not_deterministic_answers(): void
    {
        $this->weddingData();
        $this->logCalls(25);
        $thread = $this->newThread();

        $r = $this->say($thread, 'מה דעתך על סדר היום של החתונה?')->assertStatus(429);
        $this->assertSame('calls_day', $r->json('data.limit'));
        $this->assertSame('free', $r->json('data.tier'));
        $this->assertSame(25, $r->json('data.cap'));
        $this->assertCount(0, $this->fake->requests);
        $this->assertSame(0, EventAssistantMessage::where('thread_id', $thread)->count(), 'the blocked question is not stored');

        // deterministic answers still work (and still cost nothing)
        $this->say($thread, 'כמה אישרו הגעה?')->assertOk()->assertJsonPath('data.messages.1.free', true);
        $this->assertSame(25, AiUsageLog::where('user_id', $this->user->id)->where('feature', 'event_assistant')->count());
    }

    public function test_paid_plan_gets_the_higher_caps(): void
    {
        $this->logCalls(25);
        $this->paidOrder(2);
        $this->fake->push('בטח.');
        $thread = $this->newThread();

        $r = $this->say($thread, 'מה דעתך על סדר היום של החתונה?')->assertOk();
        $this->assertSame('paid', $r->json('data.quota.tier'));
        $this->assertSame(100, $r->json('data.quota.limit_day'));
        $this->assertSame(1000, $r->json('data.quota.limit_month'));
        $this->assertSame(26, $r->json('data.quota.used_today'));

        $this->logCalls(74);
        $this->say($thread, 'ועוד שאלה פתוחה אחת בבקשה?')->assertStatus(429)->assertJsonPath('data.cap', 100);
    }

    public function test_failed_provider_calls_do_not_use_the_daily_quota(): void
    {
        $this->logCalls(24);
        AiUsageLog::create([
            'user_id' => $this->user->id, 'event_id' => $this->event->id, 'feature' => 'event_assistant', 'provider' => 'fake', 'model' => 'fake',
            'status' => 'error', 'error_code' => 'ai_unavailable', 'input_tokens' => 0, 'output_tokens' => 0, 'cost_usd' => 0, 'created_at' => now(),
        ]);
        $this->fake->push('בטח.');
        $thread = $this->newThread();

        $r = $this->say($thread, 'מה דעתך על סדר היום של החתונה?')->assertOk();
        $this->assertSame(25, $r->json('data.quota.used_today'), '24 answered + this one; the failed call is not charged');
    }

    public function test_monthly_cap_counts_earlier_days(): void
    {
        $earlier = now()->startOfMonth()->addHours(1);
        if ($earlier->isSameDay(now())) {
            $earlier = now()->subMinutes(1); // first day of the month: still this month
        }
        $this->logCalls(150, $earlier->toDateTimeString());
        config(['ai.features.event_assistant.tiers.free.max_calls_per_day' => 1000]);
        $thread = $this->newThread();

        $r = $this->say($thread, 'מה דעתך על סדר היום של החתונה?')->assertStatus(429);
        $this->assertSame('calls', $r->json('data.limit'));
        $this->assertSame(150, $r->json('data.cap'));
    }

    public function test_plan_resolver_falls_back_to_free(): void
    {
        $resolver = new AiPlanResolver();
        $this->assertSame('free', $resolver->tier(null));
        $this->assertSame('free', $resolver->tier((int) $this->event->id), 'no order');
        $this->paidOrder(1);
        $this->assertSame('free', $resolver->tier((int) $this->event->id), 'trial');
        $this->paidOrder(3, StatusEnum::INACTIVE);
        $this->assertSame('free', $resolver->tier((int) $this->event->id), 'inactive order');
        $this->paidOrder(3);
        $this->assertSame('paid', $resolver->tier((int) $this->event->id), 'premium');
        $this->event->order_id = 987654321;
        $this->event->save();
        $this->assertSame('free', $resolver->tier((int) $this->event->id), 'missing order row');
        $this->assertSame('free', $resolver->tier(999999999), 'missing event');
    }
}
