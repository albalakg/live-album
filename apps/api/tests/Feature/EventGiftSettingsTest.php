<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventConfig;
use App\Models\EventHub;
use App\Models\User;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Gifts\GiftLink;
use App\Services\Messaging\VariableResolver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class EventGiftSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = new User();
        $this->user->role_id = RoleEnum::USER_ID;
        $this->user->first_name = 'Gift';
        $this->user->last_name = 'Host';
        $this->user->email = 'gift-settings-' . uniqid() . '@example.com';
        $this->user->password = 'Password1';
        $this->user->status = StatusEnum::ACTIVE;
        $this->user->save();

        $this->event = new Event();
        $this->event->user_id = $this->user->id;
        $this->event->path = 'gift-settings-' . Str::lower(Str::random(10));
        $this->event->name = 'Gift Settings Event';
        $this->event->status = StatusEnum::ACTIVE;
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
                'gift_enabled' => false,
                'gift_mode' => GiftLink::MODE_EXTERNAL_LINK,
            ]
        );
    }

    public function test_new_events_have_gifts_off_by_default(): void
    {
        $config = EventConfig::where('event_id', $this->event->id)->firstOrFail();
        $this->assertFalse((bool) $config->gift_enabled);
        $this->assertSame(GiftLink::MODE_EXTERNAL_LINK, $config->gift_mode ?: GiftLink::MODE_EXTERNAL_LINK);
        $this->assertFalse(GiftLink::isActive($config));
    }

    public function test_gift_link_validation_rejects_http_and_invalid_urls(): void
    {
        $http = $this->actingAs($this->user, 'api')->postJson(
            "/api/events/{$this->event->id}/update",
            ['config' => ['gift_link' => 'http://bit.ly/gift', 'gift_enabled' => 'true']]
        );
        $http->assertStatus(422);

        $junk = $this->actingAs($this->user, 'api')->postJson(
            "/api/events/{$this->event->id}/update",
            ['config' => ['gift_link' => 'https://', 'gift_enabled' => 'true']]
        );
        $junk->assertStatus(422);

        $long = $this->actingAs($this->user, 'api')->postJson(
            "/api/events/{$this->event->id}/update",
            ['config' => ['gift_link' => 'https://example.com/' . str_repeat('a', 500), 'gift_enabled' => 'true']]
        );
        $long->assertStatus(422);
    }

    public function test_valid_https_gift_link_is_saved_with_toggle_and_mode(): void
    {
        $response = $this->actingAs($this->user, 'api')->post(
            "/api/events/{$this->event->id}/update",
            [
                'config' => [
                    'gift_enabled' => 'true',
                    'gift_mode' => 'external_link',
                    'gift_link' => 'https://www.bitpay.co.il/app/me/ABC123',
                ],
            ]
        );

        $response->assertOk();
        $config = EventConfig::where('event_id', $this->event->id)->firstOrFail();
        $this->assertTrue((bool) $config->gift_enabled);
        $this->assertSame('external_link', $config->gift_mode);
        $this->assertSame('https://www.bitpay.co.il/app/me/ABC123', $config->gift_link);
        $this->assertTrue(GiftLink::isActive($config));
    }

    public function test_toggle_off_hides_gift_section_on_public_hub(): void
    {
        $slug = $this->publishHubWithGift('https://payboxapp.page.link/gift');

        $this->actingAs($this->user, 'api')->post(
            "/api/events/{$this->event->id}/update",
            [
                'config' => [
                    'gift_enabled' => 'false',
                    'gift_link' => 'https://payboxapp.page.link/gift',
                ],
            ]
        )->assertOk();

        $public = $this->getJson("/api/public/hubs/{$slug}")->assertOk();
        $types = collect($public->json('data.blocks'))->pluck('type')->all();
        $this->assertNotContains('GIFT', $types);
        $this->assertFalse((bool) $public->json('data.integrations.gifts_enabled'));
        $this->assertNull($public->json('data.integrations.gift_link'));

        $wish = collect($public->json('data.blocks'))->firstWhere('type', 'WISHING_WELL');
        $this->assertNotNull($wish);
        $this->assertArrayNotHasKey('payment_link', $wish['data'] ?? []);
    }

    public function test_toggle_on_with_valid_link_shows_gift_section_and_falls_back_to_event_link(): void
    {
        $slug = $this->publishHubWithGift(null);

        $this->actingAs($this->user, 'api')->post(
            "/api/events/{$this->event->id}/update",
            [
                'config' => [
                    'gift_enabled' => 'true',
                    'gift_mode' => 'external_link',
                    'gift_link' => 'https://www.bitpay.co.il/app/me/FALLBACK',
                ],
            ]
        )->assertOk();

        $public = $this->getJson("/api/public/hubs/{$slug}")->assertOk();
        $gift = collect($public->json('data.blocks'))->firstWhere('type', 'GIFT');
        $this->assertNotNull($gift);
        $this->assertSame('https://www.bitpay.co.il/app/me/FALLBACK', $gift['data']['url']);
        $this->assertTrue((bool) $public->json('data.integrations.gifts_enabled'));
        $this->assertSame('https://www.bitpay.co.il/app/me/FALLBACK', $public->json('data.integrations.gift_link'));
    }

    public function test_toggle_on_without_valid_link_is_treated_as_off_on_public_hub(): void
    {
        $slug = $this->publishHubWithGift('https://payboxapp.page.link/gift');

        $this->actingAs($this->user, 'api')->post(
            "/api/events/{$this->event->id}/update",
            [
                'config' => [
                    'gift_enabled' => 'true',
                    'gift_link' => '',
                ],
            ]
        )->assertOk();

        $public = $this->getJson("/api/public/hubs/{$slug}")->assertOk();
        $types = collect($public->json('data.blocks'))->pluck('type')->all();
        $this->assertNotContains('GIFT', $types);
        $this->assertFalse((bool) $public->json('data.integrations.gifts_enabled'));
    }

    public function test_message_variable_gift_link_is_empty_when_gifts_are_off(): void
    {
        $config = EventConfig::where('event_id', $this->event->id)->firstOrFail();
        $config->gift_link = 'https://www.bitpay.co.il/app/me/OFF';
        $config->gift_enabled = false;
        $config->save();

        $this->event->load('config');
        $vars = (new VariableResolver($this->event))->eventVars();
        $this->assertSame('', $vars['gift_link']);

        $body = "היי {{first_name}},\nמצורף קישור למתנה:\n{{gift_link}}\nהעיקר הבריאות";
        $rendered = VariableResolver::render($body, $vars + ['first_name' => 'נועה']);
        $this->assertStringNotContainsString('https://', $rendered);
        $this->assertStringNotContainsString('{{gift_link}}', $rendered);
        $this->assertStringNotContainsString('—', $rendered);
        $this->assertStringContainsString('העיקר הבריאות', $rendered);
    }

    public function test_message_variable_gift_link_renders_when_gifts_are_on(): void
    {
        $config = EventConfig::where('event_id', $this->event->id)->firstOrFail();
        $config->gift_link = 'https://www.bitpay.co.il/app/me/ON';
        $config->gift_enabled = true;
        $config->gift_mode = GiftLink::MODE_EXTERNAL_LINK;
        $config->save();

        $this->event->load('config');
        $vars = (new VariableResolver($this->event))->eventVars();
        $this->assertSame('https://www.bitpay.co.il/app/me/ON', $vars['gift_link']);

        $rendered = VariableResolver::render('קישור: {{gift_link}}', $vars);
        $this->assertSame('קישור: https://www.bitpay.co.il/app/me/ON', $rendered);
    }

    public function test_existing_gift_link_without_toggle_stays_inactive_until_enabled(): void
    {
        $config = EventConfig::where('event_id', $this->event->id)->firstOrFail();
        $config->gift_link = 'https://www.bitpay.co.il/app/me/LEGACY';
        $config->gift_enabled = false;
        $config->save();

        $this->assertFalse(GiftLink::isActive($config->fresh()));
        $this->assertSame('https://www.bitpay.co.il/app/me/LEGACY', $config->fresh()->gift_link);
    }

    private function publishHubWithGift(?string $giftUrl): string
    {
        $slug = 'gift-hub-' . Str::lower(Str::random(8));
        EventHub::create([
            'event_id' => $this->event->id,
            'slug' => $slug,
            'is_published' => true,
            'hub_config' => [
                'template_id' => 'wedding-1',
                'theme' => [
                    'palette_id' => 'default',
                    'background_type' => 'LIGHT',
                    'font_family' => 'Frank Ruhl Libre',
                    'scale' => 'M',
                    'cover' => ['stock' => 'wedding-1/hero'],
                ],
                'blocks' => [
                    [
                        'id' => 'hero1',
                        'type' => 'HERO_COUNTDOWN',
                        'enabled' => true,
                        'order' => 1,
                        'data' => [
                            'title' => 'Gal & Amit',
                            'event_date' => '2026-12-01',
                            'kicker' => 'חתונה',
                            'cover' => ['stock' => 'art/blush'],
                        ],
                    ],
                    [
                        'id' => 'gift1',
                        'type' => 'GIFT',
                        'enabled' => true,
                        'order' => 2,
                        'data' => [
                            'kicker' => 'מתנה',
                            'heading' => 'מתנה לזוג',
                            'body' => 'למי שרוצה, אפשר להעביר מתנה בקישור.',
                            'button' => 'למתנה',
                            'url' => $giftUrl,
                        ],
                    ],
                    [
                        'id' => 'wish1',
                        'type' => 'WISHING_WELL',
                        'enabled' => true,
                        'order' => 3,
                        'data' => [
                            'title' => 'ברכות',
                            'message' => 'כתבו לנו ברכה',
                            'gift_label' => 'למתנה',
                            'payment_link' => $giftUrl,
                        ],
                    ],
                    [
                        'id' => 'cta1',
                        'type' => 'SNAPSHARE_CTA',
                        'enabled' => true,
                        'order' => 4,
                        'data' => [
                            'button_text' => 'העלו תמונות',
                            'subtitle' => 'בלי אפליקציה',
                        ],
                    ],
                    [
                        'id' => 'footer1',
                        'type' => 'FOOTER',
                        'enabled' => true,
                        'order' => 5,
                        'data' => ['note' => 'SnapShare'],
                    ],
                ],
            ],
        ]);

        return $slug;
    }
}
