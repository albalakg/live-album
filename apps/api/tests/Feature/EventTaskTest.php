<?php

namespace Tests\Feature;

use App\Jobs\RecalculateEventTaskDates;
use App\Models\Event;
use App\Models\EventConfig;
use App\Models\EventTask;
use App\Models\TaskTemplate;
use App\Models\User;
use App\Services\Ai\Ai;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Tasks\TaskDueDateService;
use Carbon\Carbon;
use Database\Seeders\TaskTemplateSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Tests\TestCase;

class EventTaskTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        if (!TaskTemplate::where('event_type', 'wedding')->where('is_active', true)->exists()) {
            $this->seed(TaskTemplateSeeder::class);
        }

        $this->user = new User();
        $this->user->role_id = RoleEnum::USER_ID;
        $this->user->first_name = 'Tasks';
        $this->user->last_name = 'Host';
        $this->user->email = 'event-tasks-' . uniqid() . '@example.com';
        $this->user->password = 'Password1';
        $this->user->status = StatusEnum::ACTIVE;
        $this->user->save();

        $this->event = new Event();
        $this->event->user_id = $this->user->id;
        $this->event->path = 'event-tasks-' . Str::lower(Str::random(10));
        $this->event->name = 'חתונה לדוגמה';
        $this->event->event_type = 'wedding';
        $this->event->status = StatusEnum::PENDING;
        $this->event->starts_at = '2027-09-10 18:00:00';
        $this->event->save();

        EventConfig::firstOrCreate(
            ['event_id' => $this->event->id],
            [
                'preview_site_display_image' => true,
                'preview_site_display_name' => true,
                'preview_site_display_date' => true,
                'preview_guests_assets_in_gallery' => true,
                'preview_owners_assets_in_gallery' => true,
                'preview_qr_in_gallery' => true,
                'displayed_gallery' => 'EventGallerySingle',
                'video_upload_enabled' => true,
                'preview_link_to_album_page_from_upload_page' => true,
            ]
        );
    }

    public function test_due_date_month_clamp(): void
    {
        $svc = new TaskDueDateService();
        // Jan 31 + 1 month before from event Mar 31 → Feb 28/29
        $due = $svc->compute('2027-03-31', 1, 'month', 'before');
        $this->assertSame(2, $due->month);
        $this->assertTrue(in_array($due->day, [28, 29], true));
    }

    public function test_list_auto_applies_wedding_template(): void
    {
        $res = $this->actingAs($this->user, 'api')
            ->getJson("/api/events/{$this->event->id}/tasks");

        $res->assertOk();
        $tasks = $res->json('data.tasks');
        $this->assertIsArray($tasks);
        $this->assertGreaterThanOrEqual(30, count($tasks));
        $this->assertSame('wedding', $res->json('data.template.event_type'));
    }

    public function test_pin_immune_to_recalculate(): void
    {
        $this->actingAs($this->user, 'api')->getJson("/api/events/{$this->event->id}/tasks")->assertOk();

        $task = EventTask::where('event_id', $this->event->id)->firstOrFail();
        $task->pinned_due_date = '2027-01-15';
        $task->due_date = '2027-01-15';
        $task->save();
        $pinnedId = $task->id;
        $other = EventTask::where('event_id', $this->event->id)->where('id', '!=', $pinnedId)->firstOrFail();
        $otherDueBefore = $other->due_date?->toDateString();

        $this->event->starts_at = '2027-12-10 18:00:00';
        $this->event->save();
        (new RecalculateEventTaskDates($this->event->id))->handle(app(\App\Services\Tasks\TaskTemplateService::class));

        $task->refresh();
        $other->refresh();
        $this->assertSame('2027-01-15', $task->due_date?->toDateString());
        $this->assertNotSame($otherDueBefore, $other->due_date?->toDateString());
    }

    public function test_delete_template_task_records_removal_and_restore(): void
    {
        $this->actingAs($this->user, 'api')->getJson("/api/events/{$this->event->id}/tasks")->assertOk();
        $task = EventTask::where('event_id', $this->event->id)->whereNotNull('template_item_id')->firstOrFail();
        $itemId = $task->template_item_id;
        $key = $task->template_key;

        $this->actingAs($this->user, 'api')
            ->deleteJson("/api/events/{$this->event->id}/tasks/{$task->id}")
            ->assertOk();

        $this->assertDatabaseHas('event_task_template_removals', [
            'event_id' => $this->event->id,
            'template_item_id' => $itemId,
        ]);
        $this->assertDatabaseMissing('event_tasks', ['id' => $task->id]);

        $this->actingAs($this->user, 'api')
            ->postJson("/api/events/{$this->event->id}/tasks/restore", [
                'template_item_id' => $itemId,
            ])
            ->assertOk();

        $this->assertDatabaseHas('event_tasks', [
            'event_id' => $this->event->id,
            'template_key' => $key,
        ]);
    }

    public function test_starts_at_change_dispatches_recalculate_job(): void
    {
        Bus::fake([RecalculateEventTaskDates::class]);

        $this->actingAs($this->user, 'api')->post(
            "/api/events/{$this->event->id}/update",
            [
                'name' => $this->event->name,
                'starts_at' => '2027-11-20',
            ]
        )->assertOk();

        Bus::assertDispatched(RecalculateEventTaskDates::class);
    }

    public function test_ai_suggest_validates_schema_with_fake(): void
    {
        Ai::fake()->push([
            'suggestions' => [
                [
                    'title' => 'לבדוק תוקף דרכונים',
                    'category' => 'plan',
                    'offset_code' => '-6m',
                    'priority' => 'medium',
                    'reason' => 'רלוונטי לירח דבש',
                    'est_cost' => null,
                    'vendor_category' => null,
                    'checklist' => ['לבדוק תוקף'],
                ],
                [
                    'title' => 'bad',
                    'category' => 'not-a-real-cat',
                    'offset_code' => '0',
                    'priority' => 'low',
                    'reason' => 'x',
                ],
            ],
        ]);

        $this->actingAs($this->user, 'api')->getJson("/api/events/{$this->event->id}/tasks")->assertOk();

        $res = $this->actingAs($this->user, 'api')
            ->postJson("/api/events/{$this->event->id}/tasks/ai/suggest", ['rescue' => false]);

        $res->assertOk();
        $suggestions = $res->json('data.suggestions');
        $this->assertCount(1, $suggestions);
        $this->assertSame('לבדוק תוקף דרכונים', $suggestions[0]['title']);
        $this->assertSame(6, $suggestions[0]['offset_value']);
        $this->assertSame('month', $suggestions[0]['offset_unit']);
        $this->assertSame('before', $suggestions[0]['offset_dir']);
    }

    public function test_party_falls_back_to_birthday_template(): void
    {
        $this->event->event_type = 'party';
        $this->event->save();

        $res = $this->actingAs($this->user, 'api')
            ->getJson("/api/events/{$this->event->id}/tasks");

        $res->assertOk();
        $this->assertSame('birthday', $res->json('data.template.event_type'));
        $this->assertGreaterThan(0, count($res->json('data.tasks')));
    }
}
