<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\Event;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorClaimRequest;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Vendors\VendorWriter;
use Database\Seeders\VendorCategorySeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Unverified index listings ("פרופיל אינדקס · לא מאומת") and the owner's claim / removal requests. */
class VendorIndexAndClaimTest extends TestCase
{
    use DatabaseTransactions;

    private User $host;

    private User $admin;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VendorCategorySeeder::class);
        Vendor::query()->update(['status' => Vendor::STATUS_DRAFT]); // a dev DB may hold demo rows

        $this->host = $this->makeUser('host');
        $this->admin = $this->makeUser('admin', RoleEnum::ADMIN_ID);
        RateLimiter::clear('admin|' . $this->admin->id);

        $this->event = new Event();
        $this->event->user_id = $this->host->id;
        $this->event->path = 'vidx-' . Str::lower(Str::random(10));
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
        $u->email = 'vidx-' . $prefix . '-' . uniqid() . '@example.com';
        $u->password = 'Password1';
        $u->status = StatusEnum::ACTIVE;
        $u->save();

        return $u;
    }

    /** Facts only: no photo, no price, no owner, no email or phone. */
    private function indexVendor(array $data = [], string $status = Vendor::STATUS_ACTIVE): Vendor
    {
        return (new VendorWriter())->save(null, $data + [
            'name' => 'סטודיו אינדקס ' . uniqid(),
            'category' => 'photo',
            'city' => 'כפר סבא',
            'website' => 'https://example.com/studio',
            'instagram' => 'studio_index',
        ], ['status' => $status, 'source' => 'import', 'listing_source' => Vendor::LISTING_PUBLIC_INDEX, 'public_source_note' => 'אינסטגרם, 2026-12']);
    }

    private function registeredVendor(array $data = []): Vendor
    {
        return (new VendorWriter())->save(null, $data + [
            'name' => 'ספק רשום ' . uniqid(), 'category' => 'photo', 'city' => 'כפר סבא', 'price_from' => 5000,
            'areas' => ['sharon'], 'event_types' => ['wedding'],
        ], ['status' => Vendor::STATUS_ACTIVE, 'rating_avg' => 4.8, 'rating_count' => 60, 'verified_at' => now()]);
    }

    private function url(string $path = ''): string
    {
        return "/api/events/{$this->event->id}/vendors" . $path;
    }

    private function payload(array $over = []): array
    {
        return $over + [
            'type' => 'claim',
            'contact_name' => 'דנה כהן',
            'contact_email' => 'Dana@Example.com',
            'contact_phone' => '052-1234567',
            'proof_url' => 'https://instagram.com/studio_index',
            'notes' => 'אני הבעלים של הסטודיו',
        ];
    }

    // ───────────────────────── listings ─────────────────────────

    public function test_a_new_vendor_defaults_to_self_registered(): void
    {
        $v = $this->registeredVendor();
        $this->assertSame('self_registered', $v->listing_source);
        $this->assertFalse($v->isIndexListing());
    }

    public function test_index_listing_without_photo_price_owner_or_contact_appears_in_the_catalog(): void
    {
        $idx = $this->indexVendor(['name' => 'אינדקס בלי כלום']);
        $this->assertNull($idx->owner_user_id);
        $this->assertNull($idx->price_from);
        $this->assertNull($idx->email);
        $this->assertNull($idx->phone);
        $this->assertCount(0, $idx->media);
        $reg = $this->registeredVendor(['name' => 'רשום ומאומת']);

        $r = $this->actingAs($this->host, 'api')->getJson($this->url('/catalog'))->assertOk();
        $this->assertSame(2, $r->json('data.total'));
        $row = collect($r->json('data.vendors'))->firstWhere('name', 'אינדקס בלי כלום');
        $this->assertSame('public_index', $row['listing_source']);
        $this->assertTrue($row['is_index_listing']);
        $this->assertNull($row['cover']);
        $this->assertNull($row['price_from']);
        $this->assertFalse($row['price_on_request']);
        $this->assertNull($row['rating']);
        $this->assertFalse($row['verified']);
        $this->assertSame('photo', $row['category']['key']);
        $this->assertSame('sharon', $row['region']);

        $regRow = collect($r->json('data.vendors'))->firstWhere('name', 'רשום ומאומת');
        $this->assertSame('self_registered', $regRow['listing_source']);
        $this->assertFalse($regRow['is_index_listing']);
        $this->assertTrue($regRow['verified']);
        $this->assertNotNull($reg);
    }

    public function test_index_listing_is_never_shown_as_verified_or_featured_even_if_flags_are_set(): void
    {
        $idx = $this->indexVendor(['name' => 'דגלים']);
        $idx->forceFill(['verified_at' => now(), 'featured_until' => now()->addDay()])->save();

        $r = $this->actingAs($this->host, 'api')->getJson($this->url('/catalog'))->assertOk();
        $row = collect($r->json('data.vendors'))->firstWhere('name', 'דגלים');
        $this->assertFalse($row['verified']);
        $this->assertFalse($row['featured']);
    }

    public function test_index_listing_profile_has_public_facts_and_no_internal_source_note(): void
    {
        $idx = $this->indexVendor();

        $r = $this->actingAs($this->host, 'api')->getJson($this->url("/catalog/{$idx->id}"))->assertOk();
        $this->assertSame('public_index', $r->json('data.vendor.listing_source'));
        $this->assertTrue($r->json('data.vendor.is_index_listing'));
        $this->assertSame('https://example.com/studio', $r->json('data.vendor.website'));
        $this->assertSame('studio_index', $r->json('data.vendor.instagram'));
        $this->assertSame([], $r->json('data.vendor.media'));
        $this->assertSame([], $r->json('data.vendor.packages'));
        $this->assertStringNotContainsString('אינסטגרם, 2026-12', $r->getContent()); // internal note
        $this->assertArrayNotHasKey('email', $r->json('data.vendor'));
    }

    public function test_index_listing_works_in_recommendations_my_vendors_and_assistant_search(): void
    {
        $this->actingAs($this->host, 'api')->putJson($this->url('/prefs'), ['city' => 'כפר סבא', 'guests' => 200, 'budget' => 200000])->assertOk();
        $idx = $this->indexVendor(['name' => 'אינדקס מומלץ']);

        $rec = $this->actingAs($this->host, 'api')->getJson($this->url('/recommendations'))->assertOk();
        $card = collect($rec->json('data.sections'))->flatMap(fn ($s) => $s['vendors'])->firstWhere('name', 'אינדקס מומלץ');
        $this->assertNotNull($card);
        $this->assertTrue($card['is_index_listing']);
        $this->assertSame('public_index', $card['listing_source']);
        $this->assertNull($card['match']['estimate']); // no price: no estimate, no crash

        $this->actingAs($this->host, 'api')->postJson($this->url('/mine'), ['vendor_id' => $idx->id])->assertStatus(201);
        $mine = $this->actingAs($this->host, 'api')->getJson($this->url('/mine'))->assertOk();
        $item = $mine->json('data.items.0');
        $this->assertSame($idx->id, $item['vendor']['id']);
        $this->assertSame('public_index', $item['vendor']['listing_source']);
        $this->assertTrue($item['vendor']['is_index_listing']);
        $this->assertNull($item['estimate']);

        // The assistant's search_vendors tool runs the Hebrew keyword parser + the catalog query.
        $found = collect(\App\Services\Ai\Tools\Assistant\SearchVendorsTool::search($this->event->id, $this->host->id, 'צלם בשרון'))->pluck('name')->all();
        $this->assertContains('אינדקס מומלץ', $found);
    }

    public function test_admin_can_create_and_filter_index_listings_and_the_public_signup_cannot_set_it(): void
    {
        $c = $this->actingAs($this->admin, 'api')->postJson('/api/admin/vendors', [
            'name' => 'אולפן מהאינדקס', 'category' => 'photo', 'city' => 'חיפה', 'website' => 'https://example.com/x',
            'listing_source' => 'public_index', 'public_source_note' => 'פייסבוק',
        ])->assertOk();
        $id = $c->json('data.vendor.id');
        $this->assertSame('public_index', $c->json('data.vendor.listing_source'));
        $this->assertSame('פייסבוק', $c->json('data.vendor.public_source_note'));
        $this->assertSame('north', $c->json('data.vendor.region'));
        $this->assertFalse($c->json('data.vendor.verified'));

        $list = $this->actingAs($this->admin, 'api')->getJson('/api/admin/vendors?listing_source=public_index')->assertOk();
        $this->assertContains($id, collect($list->json('data.items'))->pluck('id')->all());
        $this->actingAs($this->admin, 'api')->getJson('/api/admin/vendors?listing_source=bogus')->assertStatus(422);

        // A signed-in user's "join as a vendor" request cannot make itself an index listing.
        $app = $this->actingAs($this->host, 'api')->postJson('/api/vendors/applications', [
            'name' => 'בקשה רגילה', 'category' => 'photo', 'city' => 'רמת גן', 'listing_source' => 'public_index', 'public_source_note' => 'x',
        ])->assertStatus(201);
        $this->assertSame('self_registered', Vendor::find($app->json('data.id'))->listing_source);
        $this->assertNull(Vendor::find($app->json('data.id'))->public_source_note);
    }

    public function test_import_command_adds_index_listings_and_skips_existing_and_removed_ones(): void
    {
        $removed = $this->indexVendor(['name' => 'הוסר בעבר'], Vendor::STATUS_SUSPENDED);
        $csv = tempnam(sys_get_temp_dir(), 'idx');
        file_put_contents($csv, implode("\n", [
            'name,category,region,city,website,instagram,note',
            'צלם חדש,photo,,רעננה,https://example.com/new,new_photo,אינסטגרם',
            'הוסר בעבר,photo,sharon,,,,',
            'קטגוריה לא קיימת,nope,sharon,,,,',
        ]));

        $this->artisan('vendors:import-index', ['file' => $csv, '--dry-run' => true])->assertExitCode(0);
        $this->assertFalse(Vendor::where('name', 'צלם חדש')->exists());

        $this->artisan('vendors:import-index', ['file' => $csv])->assertExitCode(0);
        $new = Vendor::where('name', 'צלם חדש')->firstOrFail();
        $this->assertSame('public_index', $new->listing_source);
        $this->assertSame('active', $new->status);
        $this->assertSame('import', $new->source);
        $this->assertSame('sharon', $new->region);
        $this->assertNull($new->owner_user_id);
        $this->assertSame(1, Vendor::withTrashed()->where('name', 'הוסר בעבר')->count());
        $this->assertSame('suspended', $removed->fresh()->status);
        @unlink($csv);
    }

    // ───────────────────────── claim / removal requests ─────────────────────────

    public function test_guest_can_submit_a_claim_request_and_nothing_is_emailed(): void
    {
        Mail::fake();
        $idx = $this->indexVendor();

        $r = $this->postJson("/api/vendors/{$idx->id}/claim-request", $this->payload())->assertStatus(201);
        $this->assertSame('claim', $r->json('data.type'));
        $this->assertSame('pending', $r->json('data.status'));

        $row = VendorClaimRequest::findOrFail($r->json('data.id'));
        $this->assertSame($idx->id, $row->vendor_id);
        $this->assertSame('dana@example.com', $row->contact_email); // normalised
        $this->assertSame('דנה כהן', $row->contact_name);
        $this->assertSame('052-1234567', $row->contact_phone);
        $this->assertSame('https://instagram.com/studio_index', $row->proof_url);
        $this->assertNull($row->submitted_by_user_id);
        $this->assertNotNull($row->ip_address);
        $this->assertSame('active', $idx->fresh()->status); // nothing changes until an admin decides
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_signed_in_user_can_submit_a_removal_request_with_only_required_fields(): void
    {
        $idx = $this->indexVendor();

        $r = $this->actingAs($this->host, 'api')->postJson("/api/vendors/{$idx->id}/claim-request", [
            'type' => 'removal', 'contact_name' => 'אורי לוי', 'contact_email' => 'uri@example.com',
        ])->assertStatus(201);

        $row = VendorClaimRequest::findOrFail($r->json('data.id'));
        $this->assertSame('removal', $row->type);
        $this->assertSame($this->host->id, $row->submitted_by_user_id);
        $this->assertNull($row->contact_phone);
        $this->assertNull($row->proof_url);
        $this->assertNull($row->notes);
    }

    public function test_the_same_open_request_is_not_duplicated(): void
    {
        $idx = $this->indexVendor();
        $first = $this->postJson("/api/vendors/{$idx->id}/claim-request", $this->payload())->assertStatus(201);
        $again = $this->postJson("/api/vendors/{$idx->id}/claim-request", $this->payload(['contact_email' => 'DANA@example.com']))->assertStatus(201);

        $this->assertTrue($again->json('data.duplicate'));
        $this->assertSame($first->json('data.id'), $again->json('data.id'));
        $this->assertSame(1, VendorClaimRequest::where('vendor_id', $idx->id)->count());

        // A different type from the same person is a different request.
        $this->postJson("/api/vendors/{$idx->id}/claim-request", $this->payload(['type' => 'removal']))->assertStatus(201);
        $this->assertSame(2, VendorClaimRequest::where('vendor_id', $idx->id)->count());
    }

    public function test_claim_request_validation(): void
    {
        $idx = $this->indexVendor();
        $url = "/api/vendors/{$idx->id}/claim-request";

        $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors(['type', 'contact_name', 'contact_email']);
        $this->postJson($url, $this->payload(['type' => 'delete']))->assertStatus(422)->assertJsonValidationErrors(['type']);
        $this->postJson($url, $this->payload(['contact_email' => 'not-an-email']))->assertStatus(422)->assertJsonValidationErrors(['contact_email']);
        $this->postJson($url, $this->payload(['contact_phone' => 'abc', 'notes' => str_repeat('א', 2001)]))
            ->assertStatus(422)->assertJsonValidationErrors(['contact_phone', 'notes']);
        $this->assertSame(0, VendorClaimRequest::count());
    }

    public function test_claim_request_only_for_active_index_listings(): void
    {
        $registered = $this->registeredVendor();
        $suspended = $this->indexVendor([], Vendor::STATUS_SUSPENDED);
        $pending = $this->indexVendor([], Vendor::STATUS_PENDING);

        $this->postJson("/api/vendors/{$registered->id}/claim-request", $this->payload())->assertStatus(404);
        $this->postJson("/api/vendors/{$suspended->id}/claim-request", $this->payload())->assertStatus(404);
        $this->postJson("/api/vendors/{$pending->id}/claim-request", $this->payload())->assertStatus(404);
        $this->postJson('/api/vendors/99999999/claim-request', $this->payload())->assertStatus(404);
        $this->assertSame(0, VendorClaimRequest::count());
    }

    public function test_claim_request_is_rate_limited_per_ip(): void
    {
        $idx = $this->indexVendor();
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson("/api/vendors/{$idx->id}/claim-request", $this->payload(['contact_email' => "p{$i}@example.com"]))->assertStatus(201);
        }
        $this->postJson("/api/vendors/{$idx->id}/claim-request", $this->payload(['contact_email' => 'p6@example.com']))->assertStatus(429);
        $this->assertSame(5, VendorClaimRequest::where('vendor_id', $idx->id)->count());
    }

    // ───────────────────────── admin review ─────────────────────────

    public function test_admin_lists_requests_and_non_admins_cannot(): void
    {
        $idx = $this->indexVendor(['name' => 'ברשימה']);
        $this->postJson("/api/vendors/{$idx->id}/claim-request", $this->payload())->assertStatus(201);
        $this->postJson("/api/vendors/{$idx->id}/claim-request", $this->payload(['type' => 'removal', 'contact_email' => 'x@example.com']))->assertStatus(201);

        $this->getJson('/api/admin/vendor-claim-requests')->assertStatus(401);
        $this->actingAs($this->host, 'api')->getJson('/api/admin/vendor-claim-requests')->assertStatus(403);
        $this->actingAs($this->host, 'api')->postJson('/api/admin/vendor-claim-requests/1/approve')->assertStatus(403);

        $all = $this->actingAs($this->admin, 'api')->getJson('/api/admin/vendor-claim-requests?status=pending')->assertOk();
        $this->assertSame(2, $all->json('data.meta.total'));
        $this->assertSame(2, $all->json('data.counts.pending'));
        $item = collect($all->json('data.items'))->firstWhere('type', 'claim');
        $this->assertSame('ברשימה', $item['vendor']['name']);
        $this->assertSame('dana@example.com', $item['contact_email']);
        $this->assertSame('public_index', $item['vendor']['listing_source']);

        $removals = $this->actingAs($this->admin, 'api')->getJson('/api/admin/vendor-claim-requests?type=removal')->assertOk();
        $this->assertSame(1, $removals->json('data.meta.total'));
        $this->actingAs($this->admin, 'api')->getJson('/api/admin/vendor-claim-requests?status=bogus')->assertStatus(422);
    }

    public function test_approving_a_removal_hides_the_listing_from_the_public_catalog(): void
    {
        $idx = $this->indexVendor(['name' => 'להסרה']);
        $keep = $this->indexVendor(['name' => 'נשאר']);
        $this->actingAs($this->host, 'api')->postJson($this->url('/mine'), ['vendor_id' => $idx->id])->assertStatus(201);
        $req = $this->postJson("/api/vendors/{$idx->id}/claim-request", $this->payload(['type' => 'removal']))->assertStatus(201);

        $names = fn () => collect($this->actingAs($this->host, 'api')->getJson($this->url('/catalog'))->json('data.vendors'))->pluck('name')->all();
        $this->assertContains('להסרה', $names());

        $this->actingAs($this->admin, 'api')->postJson("/api/admin/vendor-claim-requests/{$req->json('data.id')}/approve", ['note' => 'אומת מול האינסטגרם'])
            ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.vendor.status', 'suspended');

        $this->assertSame(['נשאר'], $names());
        $this->actingAs($this->host, 'api')->getJson($this->url("/catalog/{$idx->id}"))->assertStatus(404);
        $this->postJson("/api/vendors/{$idx->id}/claim-request", $this->payload(['contact_email' => 'late@example.com']))->assertStatus(404);

        $row = VendorClaimRequest::find($req->json('data.id'));
        $this->assertSame('approved', $row->status);
        $this->assertSame($this->admin->id, $row->reviewed_by);
        $this->assertNotNull($row->reviewed_at);
        $this->assertSame('suspended', $idx->fresh()->status);
        $this->assertNotNull(Vendor::find($idx->id)); // archived, not hard deleted; hosts who saved it keep their row
        $this->assertTrue(AdminAuditLog::where('target_type', 'vendor')->where('target_id', $idx->id)->where('action', 'vendor.claim_request.approved')->exists());
        $this->assertNotNull($keep);

        // Already reviewed.
        $this->actingAs($this->admin, 'api')->postJson("/api/admin/vendor-claim-requests/{$row->id}/approve")->assertStatus(409);
    }

    public function test_approving_a_claim_marks_it_approved_and_leaves_the_listing_published(): void
    {
        $idx = $this->indexVendor(['name' => 'לקיחת בעלות']);
        $req = $this->actingAs($this->host, 'api')->postJson("/api/vendors/{$idx->id}/claim-request", $this->payload())->assertStatus(201);

        $this->actingAs($this->admin, 'api')->postJson("/api/admin/vendor-claim-requests/{$req->json('data.id')}/approve")
            ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.vendor.status', 'active');

        $this->assertSame('active', $idx->fresh()->status);
        $this->assertSame('public_index', $idx->fresh()->listing_source);

        // The admin finishes the hand-over by editing the vendor: owner and verified, no longer an index listing.
        $this->actingAs($this->admin, 'api')->patchJson("/api/admin/vendors/{$idx->id}", ['listing_source' => 'self_registered', 'verified' => true])
            ->assertOk()->assertJsonPath('data.vendor.listing_source', 'self_registered')->assertJsonPath('data.vendor.verified', true);
        $this->assertSame(0, $this->actingAs($this->admin, 'api')->getJson("/api/admin/vendors/{$idx->id}")->json('data.vendor.pending_claim_requests'));
    }

    public function test_rejecting_a_request_changes_nothing_on_the_listing(): void
    {
        $idx = $this->indexVendor();
        $req = $this->postJson("/api/vendors/{$idx->id}/claim-request", $this->payload(['type' => 'removal']))->assertStatus(201);
        $this->assertSame(1, $this->actingAs($this->admin, 'api')->getJson("/api/admin/vendors/{$idx->id}")->json('data.vendor.pending_claim_requests'));

        $this->actingAs($this->admin, 'api')->postJson("/api/admin/vendor-claim-requests/{$req->json('data.id')}/reject")
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame('active', $idx->fresh()->status);
        $this->actingAs($this->admin, 'api')->postJson('/api/admin/vendor-claim-requests/99999999/reject')->assertStatus(404);
    }

    public function test_claim_requests_are_deleted_with_their_vendor_row(): void
    {
        $idx = $this->indexVendor();
        $req = $this->postJson("/api/vendors/{$idx->id}/claim-request", $this->payload())->assertStatus(201);
        $idx->forceDelete();
        $this->assertNull(VendorClaimRequest::find($req->json('data.id')));
    }
}
