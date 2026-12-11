<?php

namespace Tests\Feature;

use App\Models\BudgetTemplate;
use App\Models\Event;
use App\Models\EventBudget;
use App\Models\EventBudgetCategory;
use App\Models\EventBudgetExpense;
use App\Models\EventBudgetPayment;
use App\Models\EventBudgetQuote;
use App\Models\EventConfig;
use App\Models\EventTask;
use App\Models\EventVendor;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use Database\Seeders\BudgetTemplateSeeder;
use Database\Seeders\VendorCategorySeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class EventBudgetResetTest extends TestCase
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

        $this->user = $this->makeUser('owner');
        $this->event = $this->makeEvent($this->user);
    }

    private function makeUser(string $tag): User
    {
        $user = new User();
        $user->role_id = RoleEnum::USER_ID;
        $user->first_name = 'Budget';
        $user->last_name = 'Reset';
        $user->email = 'event-budget-reset-' . $tag . '-' . uniqid() . '@example.com';
        $user->password = 'Password1';
        $user->status = StatusEnum::ACTIVE;
        $user->save();

        return $user;
    }

    private function makeEvent(User $owner): Event
    {
        $event = new Event();
        $event->user_id = $owner->id;
        $event->path = 'event-budget-reset-' . Str::lower(Str::random(10));
        $event->name = 'חתונה לאיפוס תקציב';
        $event->event_type = 'wedding';
        $event->status = StatusEnum::PENDING;
        $event->starts_at = '2027-09-10 18:00:00';
        $event->save();

        EventConfig::firstOrCreate(['event_id' => $event->id], [
            'preview_site_display_image' => true,
            'preview_site_display_name' => true,
            'preview_site_display_date' => true,
            'preview_guests_assets_in_gallery' => true,
            'preview_owners_assets_in_gallery' => true,
            'preview_qr_in_gallery' => true,
            'displayed_gallery' => 'EventGallerySingle',
            'video_upload_enabled' => true,
            'preview_link_to_album_page_from_upload_page' => true,
        ]);

        return $event;
    }

    /** Applies the wedding template, sets budget settings, and adds a quote + a payment (which creates a task). */
    private function fillBudget(User $as, Event $event): array
    {
        $id = $event->id;
        $this->actingAs($as, 'api')->postJson("/api/events/{$id}/budget/apply-template", [
            'type' => 'wedding', 'tier' => 'mid', 'region' => 'center', 'guests' => 200,
        ])->assertOk();

        $this->actingAs($as, 'api')->patchJson("/api/events/{$id}/budget", [
            'total' => 250000,
            'reserve_pct' => 7,
            'guaranteed' => 180,
            'min_billed' => 150,
            'forecast' => ['guests' => 200, 'avg_gift' => 500],
        ])->assertOk();

        $state = $this->actingAs($as, 'api')->getJson("/api/events/{$id}/budget")->assertOk()->json('data');
        $expenseId = (int) $state['expenses'][0]['id'];

        $this->actingAs($as, 'api')->postJson("/api/events/{$id}/budget/expenses/{$expenseId}/quotes", [
            'vendor_name' => 'צלם בדיקה', 'amount' => 7000,
        ])->assertCreated();

        $pay = $this->actingAs($as, 'api')->postJson("/api/events/{$id}/budget/expenses/{$expenseId}/payments", [
            'label' => 'מקדמה', 'amount' => 2000, 'due_date' => '2027-01-15',
        ])->assertCreated();

        return [
            'budget_id' => (int) $state['budget']['id'],
            'expense_id' => $expenseId,
            'payment_id' => (int) $pay->json('data.id'),
            'task_id' => (int) $pay->json('data.task_id'),
        ];
    }

    public function test_reset_requires_auth_and_event_access(): void
    {
        $this->postJson("/api/events/{$this->event->id}/budget/reset")->assertUnauthorized();

        $filled = $this->fillBudget($this->user, $this->event);
        $other = $this->makeUser('other');

        $this->actingAs($other, 'api')
            ->postJson("/api/events/{$this->event->id}/budget/reset")
            ->assertStatus(400);

        $this->assertGreaterThan(0, EventBudgetExpense::where('budget_id', $filled['budget_id'])->count());
        $this->assertTrue(EventBudgetPayment::whereKey($filled['payment_id'])->exists());
    }

    public function test_reset_clears_items_payments_quotes_categories_and_payment_tasks(): void
    {
        $filled = $this->fillBudget($this->user, $this->event);
        $bid = $filled['budget_id'];

        $this->assertGreaterThan(5, EventBudgetExpense::where('budget_id', $bid)->count());
        $this->assertGreaterThan(0, EventBudgetCategory::where('budget_id', $bid)->count());
        $this->assertTrue(EventTask::whereKey($filled['task_id'])->exists());
        $this->assertSame('wedding', EventBudget::findOrFail($bid)->template_key);

        $manualTask = EventTask::create([
            'event_id' => $this->event->id,
            'title' => 'משימה ידנית',
            'category' => 'plan',
            'status' => EventTask::STATUS_TODO,
            'source' => EventTask::SOURCE_MANUAL,
        ]);

        $res = $this->actingAs($this->user, 'api')
            ->postJson("/api/events/{$this->event->id}/budget/reset")
            ->assertOk();

        $this->assertSame([], $res->json('data.expenses'));
        $this->assertSame([], $res->json('data.categories'));
        $this->assertSame(0, (int) $res->json('data.budget.total'));
        $this->assertNull($res->json('data.budget.template_key'));
        $this->assertNull($res->json('data.budget.reserve_pct'));
        $this->assertNull($res->json('data.budget.guaranteed'));
        $this->assertNull($res->json('data.budget.min_billed'));
        $this->assertSame([], $res->json('data.budget.forecast'));
        $this->assertNotEmpty($res->json('data.templates.templates'));

        $this->assertSame(0, EventBudgetExpense::where('budget_id', $bid)->count());
        $this->assertSame(0, EventBudgetCategory::where('budget_id', $bid)->count());
        $this->assertSame(0, EventBudgetPayment::where('expense_id', $filled['expense_id'])->count());
        $this->assertSame(0, EventBudgetQuote::where('expense_id', $filled['expense_id'])->count());
        $this->assertFalse(EventTask::whereKey($filled['task_id'])->exists());
        $this->assertTrue(EventTask::whereKey($manualTask->id)->exists());

        // GET afterwards shows the same fresh state.
        $after = $this->actingAs($this->user, 'api')->getJson("/api/events/{$this->event->id}/budget")->assertOk();
        $this->assertSame([], $after->json('data.expenses'));
        $this->assertNull($after->json('data.budget.template_key'));
    }

    public function test_reset_keeps_gifts_and_does_not_touch_other_events(): void
    {
        $filled = $this->fillBudget($this->user, $this->event);

        $otherOwner = $this->makeUser('other-owner');
        $otherEvent = $this->makeEvent($otherOwner);
        $otherFilled = $this->fillBudget($otherOwner, $otherEvent);
        $otherExpenses = EventBudgetExpense::where('budget_id', $otherFilled['budget_id'])->count();

        $this->actingAs($this->user, 'api')->postJson("/api/events/{$this->event->id}/budget/reset")->assertOk();

        $this->assertSame(0, EventBudgetExpense::where('budget_id', $filled['budget_id'])->count());
        $this->assertSame($otherExpenses, EventBudgetExpense::where('budget_id', $otherFilled['budget_id'])->count());
        $this->assertTrue(EventBudgetPayment::whereKey($otherFilled['payment_id'])->exists());
        $this->assertTrue(EventTask::whereKey($otherFilled['task_id'])->exists());
        $this->assertSame('wedding', EventBudget::findOrFail($otherFilled['budget_id'])->template_key);
        $this->assertSame(250000, (int) EventBudget::findOrFail($otherFilled['budget_id'])->total);
    }

    public function test_reset_keeps_gift_records(): void
    {
        $filled = $this->fillBudget($this->user, $this->event);
        $guest = \App\Models\EventGuest::create([
            'event_id' => $this->event->id,
            'full_name' => 'דנה כהן',
            'status' => \App\Services\Enums\EventGuestStatusEnum::CONFIRMED,
            'party_size' => 2,
        ]);
        $this->actingAs($this->user, 'api')->postJson("/api/events/{$this->event->id}/budget/gifts", [
            'event_guest_id' => $guest->id, 'amount' => 1500, 'kind' => 'bit', 'status' => 'received',
        ])->assertCreated();

        $res = $this->actingAs($this->user, 'api')->postJson("/api/events/{$this->event->id}/budget/reset")->assertOk();

        $this->assertCount(1, $res->json('data.gifts'));
        $this->assertSame(1500, (int) $res->json('data.gifts.0.amount'));
        $this->assertSame(0, EventBudgetExpense::where('budget_id', $filled['budget_id'])->count());
    }

    public function test_reset_unlinks_vendors_but_keeps_them_in_my_vendors(): void
    {
        $this->seed(VendorCategorySeeder::class);
        $cat = VendorCategory::firstOrFail();
        $vendor = Vendor::create([
            'slug' => 'reset-vendor-' . Str::lower(Str::random(8)),
            'name' => 'ספק לאיפוס',
            'category_id' => $cat->id,
            'status' => 'active',
        ]);

        $this->fillBudget($this->user, $this->event);
        $saved = $this->actingAs($this->user, 'api')
            ->postJson("/api/events/{$this->event->id}/vendors/mine", ['vendor_id' => $vendor->id])
            ->assertStatus(201);
        $mineId = (int) $saved->json('data.id');
        $link = $this->actingAs($this->user, 'api')
            ->postJson("/api/events/{$this->event->id}/vendors/mine/{$mineId}/budget")
            ->assertOk();
        $expenseId = (int) $link->json('data.expense_id');
        $this->assertSame($expenseId, (int) EventVendor::findOrFail($mineId)->budget_expense_id);

        $this->actingAs($this->user, 'api')->postJson("/api/events/{$this->event->id}/budget/reset")->assertOk();

        $row = EventVendor::find($mineId);
        $this->assertNotNull($row);
        $this->assertNull($row->budget_expense_id);
        $this->assertFalse(EventBudgetExpense::whereKey($expenseId)->exists());
    }

    public function test_reset_on_an_empty_budget_is_safe(): void
    {
        $res = $this->actingAs($this->user, 'api')
            ->postJson("/api/events/{$this->event->id}/budget/reset")
            ->assertOk();

        $this->assertSame([], $res->json('data.expenses'));
        $this->assertSame(0, (int) $res->json('data.budget.total'));
    }
}
