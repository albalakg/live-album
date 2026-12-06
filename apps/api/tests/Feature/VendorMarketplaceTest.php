<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\Event;
use App\Models\EventBudgetExpense;
use App\Models\EventVendor;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorBlockedDate;
use App\Models\VendorCategory;
use App\Models\VendorInquiry;
use App\Services\Ai\Ai;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Vendors\VendorMatchService;
use App\Services\Vendors\VendorWriter;
use Database\Seeders\VendorCategorySeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Vendor marketplace phase 1: host discovery, my vendors, inquiries, budget link, AI fallbacks, admin queue. */
class VendorMarketplaceTest extends TestCase
{
    use DatabaseTransactions;

    private User $host;

    private User $other;

    private User $admin;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VendorCategorySeeder::class);
        // Demo rows in a dev DB would change counts: hide them for this test (rolled back after).
        Vendor::query()->update(['status' => Vendor::STATUS_DRAFT]);

        $this->host = $this->makeUser('host');
        $this->other = $this->makeUser('other');
        $this->admin = $this->makeUser('admin', RoleEnum::ADMIN_ID);
        RateLimiter::clear('admin|' . $this->admin->id);

        $this->event = new Event();
        $this->event->user_id = $this->host->id;
        $this->event->path = 'vendors-' . Str::lower(Str::random(10));
        $this->event->name = 'חתונה לבדיקה';
        $this->event->event_type = 'wedding';
        $this->event->status = StatusEnum::PENDING;
        $this->event->starts_at = '2027-05-27 19:00:00';
        $this->event->save();
    }

    private function makeUser(string $prefix, int $role = RoleEnum::USER_ID): User
    {
        $u = new User();
        $u->role_id = $role;
        $u->first_name = ucfirst($prefix);
        $u->last_name = 'Tester';
        $u->email = 'vendors-' . $prefix . '-' . uniqid() . '@example.com';
        $u->password = 'Password1';
        $u->status = StatusEnum::ACTIVE;
        $u->save();

        return $u;
    }

    private function vendor(array $data, string $status = Vendor::STATUS_ACTIVE): Vendor
    {
        return (new VendorWriter())->save(null, $data + [
            'name' => 'ספק בדיקה ' . uniqid(),
            'category' => 'photo',
            'city' => 'כפר סבא',
            'price_from' => 5000,
            'areas' => ['sharon', 'dan'],
            'event_types' => ['wedding'],
            'styles' => ['romantic'],
        ], ['status' => $status, 'rating_avg' => 4.8, 'rating_count' => 60, 'response_hours' => 2, 'is_demo' => true]);
    }

    private function url(string $path = ''): string
    {
        return "/api/events/{$this->event->id}/vendors" . $path;
    }

    private function prefs(): void
    {
        $this->actingAs($this->host, 'api')->putJson($this->url('/prefs'), [
            'city' => 'כפר סבא', 'guests' => 220, 'budget' => 260000, 'styles' => ['romantic', 'rustic'],
        ])->assertOk()->assertJsonPath('data.region', 'sharon');
    }

    public function test_score_follows_the_spec_weights(): void
    {
        $this->prefs();
        $v = $this->vendor(['price_from' => 6500, 'styles' => ['romantic', 'rustic']]);
        $match = new VendorMatchService();
        $ctx = $match->context($this->event);
        $s = $match->score($v->fresh(['category', 'areas', 'tags']), $ctx);

        $this->assertSame(['location', 'budget', 'style', 'type', 'rating', 'response'], array_column($s['parts'], 'key'));
        $this->assertSame(1.0, $s['parts'][0]['value']); // same city
        $this->assertSame(1.0, $s['parts'][1]['value']); // 6,500 <= 3% of 260,000 = 7,800
        $this->assertSame(7800, $s['allocation']);
        $this->assertGreaterThanOrEqual(95, $s['total']);

        $far = $this->vendor(['city' => 'באר שבע', 'areas' => ['south'], 'price_from' => 12000]);
        $s2 = $match->score($far->fresh(['category', 'areas', 'tags']), $ctx);
        $this->assertFalse($s2['eligible']);
        $this->assertSame(0.0, $s2['parts'][1]['value']); // 12,000 > 1.5 x 7,800
    }

    public function test_recommendations_hide_busy_and_far_vendors_catalog_marks_busy(): void
    {
        $this->prefs();
        $free = $this->vendor(['name' => 'פנוי']);
        $busy = $this->vendor(['name' => 'תפוס']);
        $far = $this->vendor(['name' => 'רחוק', 'city' => 'אילת', 'areas' => ['south']]);
        VendorBlockedDate::create(['vendor_id' => $busy->id, 'date' => '2027-05-27']);
        $this->vendor(['name' => 'ממתין'], Vendor::STATUS_PENDING);

        $r = $this->actingAs($this->host, 'api')->getJson($this->url('/recommendations'))->assertOk();
        $names = collect($r->json('data.sections'))->flatMap(fn ($s) => collect($s['vendors'])->pluck('name'))->all();
        $this->assertContains('פנוי', $names);
        $this->assertNotContains('תפוס', $names);
        $this->assertNotContains('רחוק', $names);
        $this->assertNotContains('ממתין', $names);
        $this->assertSame(1, $r->json('data.stats.hidden_busy'));

        $c = $this->actingAs($this->host, 'api')->getJson($this->url('/catalog'))->assertOk();
        $this->assertSame(3, $c->json('data.total')); // pending vendor never listed
        $row = collect($c->json('data.vendors'))->firstWhere('name', 'תפוס');
        $this->assertTrue($row['busy']);

        $hidden = $this->actingAs($this->host, 'api')->getJson($this->url('/catalog?hide_busy=1'))->assertOk();
        $this->assertSame(2, $hidden->json('data.total'));

        // Booked through SnapShare for another event on the same date = busy too.
        $otherEvent = $this->event->replicate();
        $otherEvent->user_id = $this->other->id;
        $otherEvent->path = 'vendors-o-' . Str::lower(Str::random(8));
        $otherEvent->save();
        EventVendor::create(['event_id' => $otherEvent->id, 'vendor_id' => $free->id, 'status' => 'booked']);
        $c2 = $this->actingAs($this->host, 'api')->getJson($this->url('/catalog?hide_busy=true'))->assertOk();
        $this->assertSame(['רחוק'], collect($c2->json('data.vendors'))->pluck('name')->all());
        $this->assertNotNull($far);
    }

    public function test_catalog_filters_price_on_request_and_sorting(): void
    {
        $this->prefs();
        $this->vendor(['name' => 'זול', 'price_from' => 3000]);
        $this->vendor(['name' => 'יקר', 'price_from' => 9000]);
        $this->vendor(['name' => 'לפי הצעה', 'price_from' => null, 'price_on_request' => true]);
        $this->vendor(['name' => 'DJ', 'category' => 'dj', 'price_from' => 3000]);

        $r = $this->actingAs($this->host, 'api')->getJson($this->url('/catalog?category=photo&max_price=5000'))->assertOk();
        $this->assertSame(['זול'], collect($r->json('data.vendors'))->pluck('name')->all());

        $r = $this->actingAs($this->host, 'api')->getJson($this->url('/catalog?category=photo&sort=price_asc'))->assertOk();
        $this->assertSame(['זול', 'יקר', 'לפי הצעה'], collect($r->json('data.vendors'))->pluck('name')->all());
        $onReq = collect($r->json('data.vendors'))->firstWhere('name', 'לפי הצעה');
        $this->assertTrue($onReq['price_on_request']);
        $this->assertNull($onReq['price_from']);
    }

    public function test_only_the_event_owner_can_use_vendor_routes(): void
    {
        $this->vendor([]);
        $this->getJson($this->url('/recommendations'))->assertStatus(401);
        $r = $this->actingAs($this->other, 'api')->getJson($this->url('/catalog'));
        $this->assertFalse($r->json('status'));
        $this->actingAs($this->admin, 'api')->getJson($this->url('/catalog'))->assertOk();
    }

    public function test_my_vendors_flow_inquiry_and_budget_link(): void
    {
        $this->prefs();
        $v = $this->vendor(['whatsapp' => '050-1112233', 'packages' => [['name' => 'יום מלא', 'price' => 6500, 'features' => ['א', 'ב']]]]);
        $pkg = $v->packages->first();

        $saved = $this->actingAs($this->host, 'api')->postJson($this->url('/mine'), ['vendor_id' => $v->id])
            ->assertStatus(201)->assertJsonPath('data.status', 'saved');
        $id = $saved->json('data.id');

        $this->actingAs($this->host, 'api')->postJson($this->url("/catalog/{$v->id}/inquiries"), ['message' => 'שלום'])
            ->assertStatus(422);
        $inq = $this->actingAs($this->host, 'api')->postJson($this->url("/catalog/{$v->id}/inquiries"), [
            'message' => 'פנויים בתאריך?', 'consent' => true, 'share_contact' => false, 'package_id' => $pkg->id,
        ])->assertStatus(201)->assertJsonPath('data.mine.status', 'sent');
        $this->assertStringStartsWith('https://wa.me/972501112233?text=', $inq->json('data.whatsapp_url'));
        $row = VendorInquiry::latest('id')->first();
        $this->assertArrayNotHasKey('contact', $row->snapshot); // no consent to share contact details
        $this->assertNotNull($row->consent_at);

        $this->actingAs($this->host, 'api')->patchJson($this->url("/mine/{$id}"), ['status' => 'booked', 'agreed_price' => 6200])
            ->assertOk()->assertJsonPath('data.estimate', 6200);

        $link = $this->actingAs($this->host, 'api')->postJson($this->url("/mine/{$id}/budget"))->assertOk();
        $exp = EventBudgetExpense::findOrFail($link->json('data.expense_id'));
        $this->assertSame('booked', $exp->status);
        $this->assertSame(6200, (int) $exp->agreed);
        $this->assertSame('vendor:' . $v->id, $exp->vendor_ref);
        $again = $this->actingAs($this->host, 'api')->postJson($this->url("/mine/{$id}/budget"))->assertOk();
        $this->assertFalse($again->json('data.created'));

        $list = $this->actingAs($this->host, 'api')->getJson($this->url('/mine'))->assertOk();
        $this->assertSame(6200, $list->json('data.budget.used'));

        $this->actingAs($this->host, 'api')->deleteJson($this->url("/mine/{$id}"))->assertOk();
        $this->assertTrue(EventBudgetExpense::whereKey($exp->id)->exists()); // the budget keeps its expense
    }

    public function test_ai_search_uses_grok_and_falls_back_to_rules(): void
    {
        Ai::fake()->push(['category' => 'photo', 'region' => 'sharon', 'city' => null, 'max_price' => 7000, 'style' => 'romantic', 'guests' => null, 'min_rating' => null]);
        $r = $this->actingAs($this->host, 'api')->postJson($this->url('/search/ai'), ['text' => 'צלם רומנטי בשרון עד 7,000'])->assertOk();
        $this->assertSame('ai', $r->json('data.source'));
        $this->assertSame('photo', $r->json('data.filters.category'));

        Ai::fake()->push(new AiProviderException('down'));
        $r = $this->actingAs($this->host, 'api')->postJson($this->url('/search/ai'), ['text' => 'דיג׳יי בדרום עד 4000'])->assertOk();
        $this->assertSame('rules', $r->json('data.source'));
        $this->assertSame('dj', $r->json('data.filters.category'));
        $this->assertSame('south', $r->json('data.filters.region'));
        $this->assertSame(4000, $r->json('data.filters.max_price'));
    }

    public function test_explanation_falls_back_when_ai_fails(): void
    {
        $this->prefs();
        $v = $this->vendor([]);
        Ai::fake()->push(new AiProviderException('down'));
        $r = $this->actingAs($this->host, 'api')->getJson($this->url("/catalog/{$v->id}/explain"))->assertOk();
        $this->assertSame('rules', $r->json('data.source'));
        $this->assertStringContainsString('%', $r->json('data.text'));

        Ai::fake()->push(['text' => 'מתאים כי הוא באותה עיר ובתקציב.']);
        $r = $this->actingAs($this->host, 'api')->getJson($this->url("/catalog/{$v->id}/explain"))->assertOk();
        $this->assertSame('ai', $r->json('data.source'));
    }

    public function test_vendor_request_lands_pending_and_admin_approves_with_audit(): void
    {
        $r = $this->actingAs($this->other, 'api')->postJson('/api/vendors/applications', [
            'name' => 'סטודיו בקשה', 'category' => 'photo', 'city' => 'רמת גן', 'price_from' => 4000,
            'areas' => ['dan'], 'event_types' => ['wedding'],
        ])->assertStatus(201)->assertJsonPath('data.status', 'pending');
        $id = $r->json('data.id');
        $this->assertSame('dan', Vendor::find($id)->region);

        // Not visible to hosts until approved.
        $this->actingAs($this->host, 'api')->getJson($this->url("/catalog/{$id}"))->assertStatus(404);
        // Non-admin cannot reach the admin queue.
        $this->actingAs($this->other, 'api')->getJson('/api/admin/vendors?status=pending')->assertStatus(403);
        // Another user cannot edit the request.
        $this->actingAs($this->host, 'api')->patchJson("/api/vendors/applications/{$id}", ['name' => 'x y'])->assertStatus(404);

        $q = $this->actingAs($this->admin, 'api')->getJson('/api/admin/vendors?status=pending')->assertOk();
        $this->assertContains($id, collect($q->json('data.items'))->pluck('id')->all());

        $this->actingAs($this->admin, 'api')->postJson("/api/admin/vendors/{$id}/status", ['status' => 'rejected'])->assertStatus(422);
        $this->actingAs($this->admin, 'api')->postJson("/api/admin/vendors/{$id}/status", ['status' => 'active'])
            ->assertOk()->assertJsonPath('data.vendor.status', 'active');
        $this->assertTrue(AdminAuditLog::where('target_type', 'vendor')->where('target_id', $id)->where('action', 'vendor.status')->exists());
        $this->actingAs($this->host, 'api')->getJson($this->url("/catalog/{$id}"))->assertOk();

        // Owner can no longer edit once active (closed catalog).
        $this->actingAs($this->other, 'api')->patchJson("/api/vendors/applications/{$id}", ['name' => 'שם חדש'])->assertStatus(404);
    }

    public function test_signup_is_enabled_by_default_and_can_be_turned_off(): void
    {
        $this->assertTrue(config('vendors.signup_enabled'));
        $dash = $this->actingAs($this->other, 'api')->getJson('/api/vendors/applications')->assertOk();
        $this->assertTrue($dash->json('data.signup_enabled'));
        $this->assertNotEmpty($dash->json('data.categories'));

        config(['vendors.signup_enabled' => false]);
        $this->actingAs($this->other, 'api')->postJson('/api/vendors/applications', [
            'name' => 'סטודיו סגור', 'category' => 'photo', 'city' => 'רמת גן',
        ])->assertStatus(403);
        $this->assertFalse($this->actingAs($this->other, 'api')->getJson('/api/vendors/applications')->json('data.signup_enabled'));
    }

    public function test_admin_crud(): void
    {
        $c = $this->actingAs($this->admin, 'api')->postJson('/api/admin/vendors', [
            'name' => 'אולם אדמין', 'category' => 'venue', 'city' => 'חיפה', 'price_from' => 300,
            'capacity_min' => 100, 'capacity_max' => 400, 'styles' => ['classic'], 'verified' => true,
            'packages' => [['name' => 'בסיסי', 'price' => 300, 'unit' => 'head', 'features' => ['תפריט']]],
        ])->assertOk();
        $id = $c->json('data.vendor.id');
        $this->assertSame('active', $c->json('data.vendor.status'));
        $this->assertSame('head', $c->json('data.vendor.price_unit'));
        $this->assertSame('north', $c->json('data.vendor.region'));

        $this->actingAs($this->admin, 'api')->patchJson("/api/admin/vendors/{$id}", ['price_on_request' => true, 'price_from' => null])
            ->assertOk()->assertJsonPath('data.vendor.price_on_request', true);
        $this->actingAs($this->admin, 'api')->deleteJson("/api/admin/vendors/{$id}")->assertOk();
        $this->assertSoftDeleted('vendors', ['id' => $id]);
        $this->assertSame(3, AdminAuditLog::where('target_type', 'vendor')->where('target_id', $id)->count());
        $this->assertNotNull(VendorCategory::where('key', 'venue')->first());
    }
}
