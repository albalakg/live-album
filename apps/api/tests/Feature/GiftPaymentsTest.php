<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventConfig;
use App\Models\EventHub;
use App\Models\GiftPayment;
use App\Models\User;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Gifts\GiftSettingsService;
use App\Services\Gifts\MockGiftPaymentDriver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class GiftPaymentsTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private Event $event;

    private string $slug;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'gifts.payments_enabled' => true,
            'gifts.mock.outcome' => 'success',
            'gifts.mock.secret' => 'test-gift-secret',
            'gifts.mock.page_enabled' => true,
            'app.env' => 'testing',
        ]);

        $this->user = $this->makeUser('gift-pay');
        $this->event = $this->makeEvent($this->user, 'gift-pay');
        EventConfig::firstOrCreate(['event_id' => $this->event->id], [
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
        $this->slug = 'gift-pay-' . Str::lower(Str::random(8));
        EventHub::create([
            'event_id' => $this->event->id,
            'slug' => $this->slug,
            'is_published' => true,
            'hub_config' => ['theme' => [], 'blocks' => []],
        ]);
        $settings = (new GiftSettingsService())->forEvent($this->event->id);
        $settings->mode = 'payments';
        $settings->min_amount = 1800;
        $settings->max_amount = 500000;
        $settings->fee_percent = 2.5;
        $settings->fee_payer = 'guest';
        $settings->save();
    }

    public function test_flag_off_returns_404_for_payment_routes(): void
    {
        config(['gifts.payments_enabled' => false]);
        $this->getJson("/api/public/gifts/{$this->slug}")->assertStatus(404);
        $this->postJson("/api/public/gifts/{$this->slug}/pay", [
            'gift_amount' => 18000,
            'payer_name' => 'נועה',
        ])->assertStatus(404);
        $this->actingAs($this->user, 'api')->getJson("/api/events/{$this->event->id}/gifts/payments")->assertStatus(404);
        $this->postJson('/api/public/gifts/callback', [])->assertStatus(404);
    }

    public function test_happy_path_marks_gift_paid_once(): void
    {
        $create = $this->postJson("/api/public/gifts/{$this->slug}/pay", [
            'gift_amount' => 18000,
            'payer_name' => 'נועה כהן',
            'payer_contact' => '0500000000',
            'blessing' => 'מזל טוב',
        ])->assertCreated();

        $publicId = $create->json('data.public_id');
        $payment = GiftPayment::where('public_id', $publicId)->firstOrFail();
        $this->assertSame(18000, $payment->gift_amount);
        $this->assertSame(450, $payment->fee_amount);
        $this->assertSame(18450, $payment->total_amount);
        $this->assertSame('pending', $payment->status);

        $this->postJson('/api/public/gifts/mock/pages/' . $payment->provider_page_id . '/complete', [
            'outcome' => 'success',
        ])->assertOk()->assertJsonPath('data.status', 'paid');

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertNotNull($payment->provider_transaction_id);
        $this->assertSame(1, GiftPayment::where('event_id', $this->event->id)->where('status', 'paid')->count());

        $this->getJson('/api/public/gifts/payments/' . $publicId)
            ->assertOk()
            ->assertJsonPath('data.status', 'paid');
    }

    public function test_duplicate_callback_does_not_create_a_second_paid_gift(): void
    {
        $payment = $this->startPayment();
        $driver = new MockGiftPaymentDriver();
        $first = $driver->completeMockPage($payment->provider_page_id, 'success');
        $this->call('POST', '/api/public/gifts/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_GIFT_SIGNATURE' => $first['signature'],
        ], $first['raw'])->assertOk();

        $this->call('POST', '/api/public/gifts/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_GIFT_SIGNATURE' => $first['signature'],
        ], $first['raw'])->assertOk();

        $this->assertSame(1, GiftPayment::where('event_id', $this->event->id)->count());
        $this->assertSame(1, GiftPayment::where('event_id', $this->event->id)->where('status', 'paid')->count());
    }

    public function test_changed_amount_in_callback_is_not_marked_paid(): void
    {
        $payment = $this->startPayment();
        config(['gifts.mock.outcome' => 'amount_mismatch']);
        $driver = new MockGiftPaymentDriver();
        $cb = $driver->completeMockPage($payment->provider_page_id, 'amount_mismatch');
        $this->call('POST', '/api/public/gifts/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_GIFT_SIGNATURE' => $cb['signature'],
        ], $cb['raw'])->assertOk();

        $payment->refresh();
        $this->assertNotSame('paid', $payment->status);
        $this->assertTrue((bool) $payment->flagged);
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $payment = $this->startPayment();
        $raw = json_encode([
            'payment_id' => $payment->public_id,
            'page_id' => $payment->provider_page_id,
            'transaction_id' => 'mocktx_bad',
            'amount' => $payment->total_amount,
            'currency' => 'ILS',
            'status' => 'paid',
        ]);
        $this->call('POST', '/api/public/gifts/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_GIFT_SIGNATURE' => 'deadbeef',
        ], $raw)->assertStatus(401);

        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_non_owner_cannot_list_gifts(): void
    {
        $other = $this->makeUser('gift-other');
        $this->actingAs($other, 'api')
            ->getJson("/api/events/{$this->event->id}/gifts/payments")
            ->assertStatus(404);
    }

    public function test_amount_validation_min_max_and_cap(): void
    {
        $this->postJson("/api/public/gifts/{$this->slug}/pay", [
            'gift_amount' => 100,
            'payer_name' => 'נועה',
        ])->assertStatus(422);

        $this->postJson("/api/public/gifts/{$this->slug}/pay", [
            'gift_amount' => 600000,
            'payer_name' => 'נועה',
        ])->assertStatus(422);

        config(['gifts.absolute_cap_agorot' => 20000]);
        $this->postJson("/api/public/gifts/{$this->slug}/pay", [
            'gift_amount' => 25000,
            'payer_name' => 'נועה',
        ])->assertStatus(422);
    }

    public function test_create_payment_is_rate_limited_per_ip(): void
    {
        config(['gifts.rate_limit.per_ip_per_minute' => 2]);
        RateLimiter::clear('gift-create-ip:' . '127.0.0.1');
        // Named route limiter uses the same IP bucket.
        $payload = ['gift_amount' => 18000, 'payer_name' => 'נועה'];
        $this->postJson("/api/public/gifts/{$this->slug}/pay", $payload)->assertCreated();
        $this->postJson("/api/public/gifts/{$this->slug}/pay", $payload)->assertCreated();
        $this->postJson("/api/public/gifts/{$this->slug}/pay", $payload)->assertStatus(429);
    }

    public function test_owner_can_list_gifts_and_mark_thanks(): void
    {
        $payment = $this->startPayment();
        $this->postJson('/api/public/gifts/mock/pages/' . $payment->provider_page_id . '/complete', [
            'outcome' => 'success',
        ])->assertOk();

        $list = $this->actingAs($this->user, 'api')
            ->getJson("/api/events/{$this->event->id}/gifts/payments")
            ->assertOk();
        $this->assertSame('נועה', $list->json('data.0.payer_name'));

        $this->actingAs($this->user, 'api')
            ->patchJson("/api/events/{$this->event->id}/gifts/payments/{$payment->public_id}/thanks", [
                'thanks_sent' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.thanks_sent', true);
    }

    private function startPayment(): GiftPayment
    {
        $create = $this->postJson("/api/public/gifts/{$this->slug}/pay", [
            'gift_amount' => 18000,
            'payer_name' => 'נועה',
        ])->assertCreated();

        return GiftPayment::where('public_id', $create->json('data.public_id'))->firstOrFail();
    }

    private function makeUser(string $prefix): User
    {
        $user = new User();
        $user->role_id = RoleEnum::USER_ID;
        $user->first_name = 'Gift';
        $user->last_name = 'Host';
        $user->email = $prefix . '-' . uniqid() . '@example.com';
        $user->password = 'Password1';
        $user->status = StatusEnum::ACTIVE;
        $user->save();

        return $user;
    }

    private function makeEvent(User $user, string $prefix): Event
    {
        $event = new Event();
        $event->user_id = $user->id;
        $event->path = $prefix . '-' . Str::lower(Str::random(10));
        $event->name = 'Gift Payments Event';
        $event->status = StatusEnum::ACTIVE;
        $event->save();

        return $event;
    }
}
