<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorArea;
use App\Models\VendorMedia;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Vendors\VendorWriter;
use Database\Seeders\VendorCategorySeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Plain text search (q) on the event vendor catalog. */
class VendorCatalogTextSearchTest extends TestCase
{
    use DatabaseTransactions;

    private User $host;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VendorCategorySeeder::class);
        Vendor::query()->update(['status' => Vendor::STATUS_DRAFT]);

        $this->host = new User();
        $this->host->role_id = RoleEnum::USER_ID;
        $this->host->first_name = 'Host';
        $this->host->last_name = 'Tester';
        $this->host->email = 'vq-' . uniqid() . '@example.com';
        $this->host->password = 'Password1';
        $this->host->status = StatusEnum::ACTIVE;
        $this->host->save();

        $this->event = new Event();
        $this->event->user_id = $this->host->id;
        $this->event->path = 'vq-' . Str::lower(Str::random(10));
        $this->event->name = 'חתונה לבדיקה';
        $this->event->event_type = 'wedding';
        $this->event->status = StatusEnum::PENDING;
        $this->event->starts_at = '2027-05-27 19:00:00';
        $this->event->save();
    }

    private function vendor(array $data): Vendor
    {
        return (new VendorWriter())->save(null, $data + [
            'name' => 'ספק ' . uniqid(),
            'category' => 'flowers',
            'city' => 'באר שבע',
            'region' => 'south',
            'areas' => [],
            'styles' => [],
            'event_types' => [],
            'price_from' => 5000,
        ], ['status' => Vendor::STATUS_ACTIVE]);
    }

    /** @return string[] sorted vendor names */
    private function search(string $q, string $extra = ''): array
    {
        $r = $this->actingAs($this->host, 'api')
            ->getJson("/api/events/{$this->event->id}/vendors/catalog?q=" . rawurlencode($q) . $extra)
            ->assertOk();

        $names = collect($r->json('data.vendors'))->pluck('name')->all();
        sort($names);

        return $names;
    }

    public function test_matches_name_case_insensitively_and_partially(): void
    {
        $this->vendor(['name' => 'Alpha Studio']);
        $this->vendor(['name' => 'בית אחר']);
        $this->assertSame(['Alpha Studio'], $this->search('lpha stu'));
        $this->assertSame(['Alpha Studio'], $this->search('ALPHA'));
    }

    public function test_matches_city_and_service_area_city(): void
    {
        $this->vendor(['name' => 'חיפאי', 'city' => 'חיפה', 'region' => 'north']);
        $area = $this->vendor(['name' => 'מגיע לחיפה']);
        VendorArea::create(['vendor_id' => $area->id, 'region' => 'north', 'city' => 'חיפה']);
        $this->vendor(['name' => 'דרומי']);
        $this->assertSame(['חיפאי', 'מגיע לחיפה'], $this->search('חיפה'));
    }

    public function test_matches_hebrew_region_name_and_region_key(): void
    {
        $this->vendor(['name' => 'שרוני', 'city' => 'נתניה', 'region' => 'sharon']);
        $served = $this->vendor(['name' => 'משרת שרון']);
        VendorArea::create(['vendor_id' => $served->id, 'region' => 'sharon', 'city' => null]);
        $this->vendor(['name' => 'דרומי']);
        $this->assertSame(['משרת שרון', 'שרוני'], $this->search('שרון'));
        $this->assertSame(['משרת שרון', 'שרוני'], $this->search('השרון'));
        $this->assertSame(['משרת שרון', 'שרוני'], $this->search('sharon'));
    }

    public function test_matches_hebrew_category_name_and_key(): void
    {
        $this->vendor(['name' => 'צלם', 'category' => 'photo']);
        $this->vendor(['name' => 'פרחים']);
        $this->assertSame(['צלם'], $this->search('צילום'));
        $this->assertSame(['צלם'], $this->search('photo'));
    }

    public function test_matches_website_instagram_bio_tagline_styles_and_captions(): void
    {
        $this->vendor(['name' => 'אתר', 'website' => 'https://www.GoldenLens.example']);
        $this->vendor(['name' => 'אינסטגרם', 'instagram' => '@golden_gram']);
        $this->vendor(['name' => 'תיאור', 'bio' => 'מתמחים בצילום רחפן']);
        $this->vendor(['name' => 'כותרת', 'tagline' => 'רגעים קסומים']);
        $this->vendor(['name' => 'סגנון', 'styles' => ['boho']]);
        $m = $this->vendor(['name' => 'מדיה']);
        VendorMedia::create(['vendor_id' => $m->id, 'path' => 'x.jpg', 'kind' => 'image', 'caption' => 'חופה בלילה', 'position' => 1]);
        $this->vendor(['name' => 'כלום']);

        $this->assertSame(['אתר'], $this->search('goldenlens'));
        $this->assertSame(['אינסטגרם'], $this->search('GOLDEN_GRAM'));
        $this->assertSame(['תיאור'], $this->search('רחפן'));
        $this->assertSame(['כותרת'], $this->search('קסומים'));
        $this->assertSame(['סגנון'], $this->search('בוהו'));
        $this->assertSame(['מדיה'], $this->search('חופה'));
    }

    public function test_no_match_returns_empty_and_wildcards_are_literal(): void
    {
        $this->vendor(['name' => 'רגיל']);
        $this->assertSame([], $this->search('zzzqqq-לא-קיים'));
        $this->assertSame([], $this->search('%'));
        $this->assertSame([], $this->search('_'));
        $this->assertSame(['רגיל'], $this->search('  רגיל  '));
    }

    public function test_combines_with_category_filter_using_and(): void
    {
        $this->vendor(['name' => 'אור זהב צילום', 'category' => 'photo']);
        $this->vendor(['name' => 'אור זהב DJ', 'category' => 'dj']);
        $this->assertSame(['אור זהב DJ', 'אור זהב צילום'], $this->search('אור זהב'));
        $this->assertSame(['אור זהב DJ'], $this->search('אור זהב', '&category=dj'));
        // "צילום" matches the photo category by name, but the dj filter still applies.
        $this->assertSame([], $this->search('צילום', '&category=dj'));
    }

    public function test_q_longer_than_100_chars_is_rejected(): void
    {
        $this->actingAs($this->host, 'api')
            ->getJson("/api/events/{$this->event->id}/vendors/catalog?q=" . str_repeat('a', 101))
            ->assertStatus(422);
    }
}
