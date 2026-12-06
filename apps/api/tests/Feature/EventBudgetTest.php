<?php

namespace Tests\Feature;

use App\Models\BudgetTemplate;
use App\Models\Event;
use App\Models\EventBudgetExpense;
use App\Models\EventBudgetPayment;
use App\Models\EventConfig;
use App\Models\EventGuest;
use App\Models\EventGuestGroup;
use App\Models\EventTask;
use App\Models\User;
use App\Services\Enums\EventGuestStatusEnum;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use Database\Seeders\BudgetTemplateSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class EventBudgetTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        if (!BudgetTemplate::where('event_type', 'wedding')->where('is_active', true)->exists()) {
            $this->seed(BudgetTemplateSeeder::class);
        }

        $this->user = new User();
        $this->user->role_id = RoleEnum::USER_ID;
        $this->user->first_name = 'Budget';
        $this->user->last_name = 'Host';
        $this->user->email = 'event-budget-' . uniqid() . '@example.com';
        $this->user->password = 'Password1';
        $this->user->status = StatusEnum::ACTIVE;
        $this->user->save();

        $this->event = new Event();
        $this->event->user_id = $this->user->id;
        $this->event->path = 'event-budget-' . Str::lower(Str::random(10));
        $this->event->name = 'חתונה לתקציב';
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

    public function test_index_auto_creates_empty_budget(): void
    {
        $res = $this->actingAs($this->user, 'api')
            ->getJson("/api/events/{$this->event->id}/budget");

        $res->assertOk();
        $this->assertSame(0, $res->json('data.budget.total'));
        $this->assertTrue($res->json('data.show_income'));
        $this->assertNotEmpty($res->json('data.templates.templates'));
    }

    public function test_apply_template_adds_idea_expenses(): void
    {
        $res = $this->actingAs($this->user, 'api')
            ->postJson("/api/events/{$this->event->id}/budget/apply-template", [
                'type' => 'wedding',
                'tier' => 'mid',
                'region' => 'center',
                'guests' => 200,
            ]);

        $res->assertOk();
        $this->assertGreaterThan(5, (int) $res->json('data.added'));
        $this->assertGreaterThan(5, count($res->json('data.state.expenses')));
        $this->assertSame('idea', $res->json('data.state.expenses.0.status'));
    }

    public function test_payment_creates_pinned_task_and_mark_paid_closes_it(): void
    {
        $expenseRes = $this->actingAs($this->user, 'api')
            ->postJson("/api/events/{$this->event->id}/budget/expenses", [
                'title' => 'צילום',
                'planned' => 6000,
                'agreed' => 6000,
                'status' => 'booked',
            ]);
        $expenseRes->assertCreated();
        $expenseId = (int) $expenseRes->json('data.id');

        $payRes = $this->actingAs($this->user, 'api')
            ->postJson("/api/events/{$this->event->id}/budget/expenses/{$expenseId}/payments", [
                'label' => 'מקדמה',
                'amount' => 2000,
                'due_date' => '2027-01-15',
            ]);
        $payRes->assertCreated();
        $paymentId = (int) $payRes->json('data.id');
        $taskId = (int) $payRes->json('data.task_id');
        $this->assertGreaterThan(0, $taskId);

        $task = EventTask::findOrFail($taskId);
        $this->assertSame('2027-01-15', $task->pinned_due_date?->toDateString());
        $this->assertSame(EventTask::STATUS_TODO, $task->status);
        $this->assertSame($this->user->id, $task->owner_user_id);

        $this->actingAs($this->user, 'api')
            ->postJson("/api/events/{$this->event->id}/budget/expenses/{$expenseId}/payments/{$paymentId}/paid")
            ->assertOk();

        $task->refresh();
        $this->assertSame(EventTask::STATUS_DONE, $task->status);
        $this->assertNotNull(EventBudgetPayment::find($paymentId)?->paid_at);
    }

    public function test_gift_links_to_guest(): void
    {
        $group = EventGuestGroup::create([
            'event_id' => $this->event->id,
            'name' => 'משפחה',
            'side' => 'bride',
        ]);
        $guest = EventGuest::create([
            'event_id' => $this->event->id,
            'full_name' => 'דנה כהן',
            'status' => EventGuestStatusEnum::CONFIRMED,
            'party_size' => 2,
            'group_id' => $group->id,
        ]);

        $res = $this->actingAs($this->user, 'api')
            ->postJson("/api/events/{$this->event->id}/budget/gifts", [
                'event_guest_id' => $guest->id,
                'amount' => 1500,
                'kind' => 'bit',
                'status' => 'received',
            ]);

        $res->assertCreated();
        $this->assertSame($guest->id, (int) $res->json('data.event_guest_id'));
        $this->assertSame(1500, (int) $res->json('data.amount'));

        $this->actingAs($this->user, 'api')
            ->putJson("/api/events/{$this->event->id}/budget/group-avgs/{$group->id}", [
                'avg_per_couple' => 1200,
            ])
            ->assertOk()
            ->assertJsonPath('data.avg_per_couple', 1200);
    }

    public function test_corporate_hides_income_flag(): void
    {
        $this->event->event_type = 'corporate';
        $this->event->save();

        $res = $this->actingAs($this->user, 'api')
            ->getJson("/api/events/{$this->event->id}/budget");

        $res->assertOk();
        $this->assertFalse($res->json('data.show_income'));
    }

    public function test_unauthorized_user_denied(): void
    {
        $other = new User();
        $other->role_id = RoleEnum::USER_ID;
        $other->first_name = 'Other';
        $other->last_name = 'User';
        $other->email = 'event-budget-other-' . uniqid() . '@example.com';
        $other->password = 'Password1';
        $other->status = StatusEnum::ACTIVE;
        $other->save();

        $this->actingAs($other, 'api')
            ->getJson("/api/events/{$this->event->id}/budget")
            ->assertStatus(400);
    }

    public function test_split_payments_creates_three_rows(): void
    {
        $expense = EventBudgetExpense::create([
            'budget_id' => \App\Models\EventBudget::firstOrCreate(
                ['event_id' => $this->event->id],
                ['total' => 0, 'currency' => 'ILS']
            )->id,
            'title' => 'DJ',
            'agreed' => 4500,
            'status' => 'booked',
        ]);

        $res = $this->actingAs($this->user, 'api')
            ->postJson("/api/events/{$this->event->id}/budget/expenses/{$expense->id}/payments/split", [
                'base_due' => '2027-02-01',
            ]);

        $res->assertOk();
        $this->assertCount(3, $res->json('data'));
        $sum = collect($res->json('data'))->sum('amount');
        $this->assertSame(4500, $sum);
        $this->assertNotNull($res->json('data.0.task_id'));
    }
}
