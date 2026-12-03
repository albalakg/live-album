<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\Event;
use App\Models\EventEntitlement;
use App\Models\EventWhatsAppSetting;
use App\Models\Order;
use App\Models\User;
use App\Models\UserResetPassword;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Enums\SubscriptionEnum;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

/** /api/admin/*: admin-only access, the main reads, every mutation audited, protected events refused. */
class AdminApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $member;

    private Event $event;

    private int $auditBaseline = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.protected_event_ids' => [6], 'app.client_url' => 'http://client.test']);
        $this->admin = $this->makeUser('admin', RoleEnum::ADMIN_ID);
        $this->member = $this->makeUser('member');
        $this->event = $this->makeEvent($this->member, SubscriptionEnum::PREMIUM_ID, StatusEnum::ACTIVE);
        RateLimiter::clear('admin|' . $this->admin->id);
        $this->auditBaseline = AdminAuditLog::max('id') ?? 0;
    }

    private function makeUser(string $prefix, int $role = RoleEnum::USER_ID, int $status = StatusEnum::ACTIVE): User
    {
        $u = new User();
        $u->role_id = $role;
        $u->first_name = ucfirst($prefix);
        $u->last_name = 'Tester';
        $u->email = $prefix . '-' . uniqid() . '@example.com';
        $u->password = 'Password1';
        $u->status = $status;
        $u->save();

        return $u;
    }

    private function makeEvent(User $owner, int $subscription_id, int $status): Event
    {
        $order = new Order();
        $order->user_id = $owner->id;
        $order->subscription_id = $subscription_id;
        $order->order_number = (string) random_int(10000000, 99999999);
        $order->status = StatusEnum::ACTIVE;
        $order->price = 300;
        $order->paid_at = now();
        $order->save();

        $e = new Event();
        $e->user_id = $owner->id;
        $e->order_id = $order->id;
        $e->path = 'adm-' . Str::lower(Str::random(10));
        $e->name = 'Admin QA Wedding';
        $e->event_type = 'wedding';
        $e->status = $status;
        $e->starts_at = now()->subDay()->format('Y-m-d H:i:s');
        $e->finished_at = now()->format('Y-m-d H:i:s');
        $e->save();

        return $e;
    }

    /** Only rows written by this test (the dev DB may already hold audit rows). */
    private function newAudit()
    {
        return AdminAuditLog::where('id', '>', $this->auditBaseline);
    }

    private function asAdmin(string $method, string $uri, array $data = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin, 'api')
            ->withHeader('X-Admin-Environment', 'local')
            ->json($method, '/api/admin' . $uri, $data);
    }

    // ───────────── authorization ─────────────

    public function test_guest_gets_401_on_every_admin_route(): void
    {
        foreach ($this->routes() as [$method, $uri]) {
            $this->json($method, '/api/admin' . $uri)->assertStatus(401);
        }
    }

    public function test_non_admin_gets_403_on_every_admin_route_and_nothing_changes(): void
    {
        foreach ($this->routes() as [$method, $uri]) {
            $this->asAdmin($method, $uri, ['status' => 'disabled', 'first_name' => 'Hacked', 'seating_addon' => true], $this->member)
                ->assertStatus(403);
        }
        $this->assertSame('Member', $this->member->fresh()->first_name);
        $this->assertSame(StatusEnum::ACTIVE, (int) $this->event->fresh()->status);
        $this->assertSame(0, $this->newAudit()->count());
    }

    public function test_disabled_admin_gets_403(): void
    {
        $this->admin->status = StatusEnum::INACTIVE;
        $this->admin->save();
        $this->asAdmin('GET', '/me')->assertStatus(403);
    }

    private function routes(): array
    {
        $u = $this->member->id;
        $e = $this->event->id;

        return [
            ['GET', '/me'], ['GET', '/dashboard'], ['GET', '/users'], ['GET', "/users/{$u}"],
            ['PATCH', "/users/{$u}"], ['POST', "/users/{$u}/status"], ['POST', "/users/{$u}/password-reset-link"],
            ['GET', '/events'], ['GET', "/events/{$e}"], ['PATCH', "/events/{$e}/features"],
            ['POST', "/events/{$e}/archive"], ['POST', "/events/{$e}/unarchive"], ['GET', '/audit-logs'],
        ];
    }

    // ───────────── reads ─────────────

    public function test_me_and_dashboard(): void
    {
        $this->asAdmin('GET', '/me')->assertOk()->assertJsonPath('data.email', $this->admin->email)->assertJsonPath('data.role', 'admin');
        $r = $this->asAdmin('GET', '/dashboard')->assertOk();
        $this->assertGreaterThanOrEqual(2, $r->json('data.users.total'));
        $this->assertGreaterThanOrEqual(1, $r->json('data.users.admins'));
        $this->assertGreaterThanOrEqual(1, $r->json('data.events.total'));
    }

    public function test_users_list_search_filter_and_pagination(): void
    {
        $r = $this->asAdmin('GET', '/users?q=' . urlencode($this->member->email))->assertOk();
        $this->assertSame(1, $r->json('data.meta.total'));
        $r->assertJsonPath('data.items.0.id', $this->member->id)
            ->assertJsonPath('data.items.0.events_count', 1)
            ->assertJsonPath('data.items.0.status', 'active')
            ->assertJsonPath('data.items.0.role', 'user');
        $this->assertArrayNotHasKey('password', $r->json('data.items.0'));

        $this->asAdmin('GET', '/users?role=admin&per_page=100')->assertOk()
            ->assertJsonFragment(['email' => $this->admin->email]);
        $ids = collect($this->asAdmin('GET', '/users?plan=' . SubscriptionEnum::PREMIUM_ID . '&per_page=100')->json('data.items'))->pluck('id');
        $this->assertContains($this->member->id, $ids);
        $this->assertNotContains($this->admin->id, $ids);

        $this->asAdmin('GET', '/users?per_page=1')->assertOk()->assertJsonPath('data.meta.per_page', 1)->assertJsonCount(1, 'data.items');
        $this->asAdmin('GET', '/users?status=bogus')->assertStatus(422);
        $this->asAdmin('GET', '/users?per_page=1000')->assertStatus(422);
    }

    public function test_user_detail_includes_their_events(): void
    {
        $this->asAdmin('GET', "/users/{$this->member->id}")->assertOk()
            ->assertJsonPath('data.user.email', $this->member->email)
            ->assertJsonPath('data.events.0.id', $this->event->id)
            ->assertJsonPath('data.events.0.plan.slug', 'premium');
        $this->asAdmin('GET', '/users/999999999')->assertStatus(404);
    }

    public function test_events_list_and_detail(): void
    {
        $r = $this->asAdmin('GET', '/events?q=' . $this->event->path)->assertOk();
        $this->assertSame(1, $r->json('data.meta.total'));
        $r->assertJsonPath('data.items.0.owner.email', $this->member->email)
            ->assertJsonPath('data.items.0.status', 'active')
            ->assertJsonPath('data.items.0.plan.files_allowed', 5000);
        $this->assertNotNull($r->json('data.items.0.expires_at'));

        $this->asAdmin('GET', '/events?status=active&plan=' . SubscriptionEnum::PREMIUM_ID . '&event_type=wedding&per_page=100')->assertOk()
            ->assertJsonFragment(['path' => $this->event->path]);
        $this->asAdmin('GET', '/events?starts_from=2026-12-10&starts_to=2026-12-01')->assertStatus(422);

        $this->asAdmin('GET', "/events/{$this->event->id}")->assertOk()
            ->assertJsonPath('data.event.files.total', 0)
            ->assertJsonPath('data.features.seating.addon_unlocked', false)
            ->assertJsonPath('data.features.messaging.pro_addon', false);
        $this->asAdmin('GET', '/events/999999999')->assertStatus(404);
    }

    // ───────────── user mutations ─────────────

    public function test_edit_user_validates_and_audits_before_and_after(): void
    {
        $old = $this->member->email;
        $this->asAdmin('PATCH', "/users/{$this->member->id}", ['email' => 'not-an-email'])->assertStatus(422);
        $this->asAdmin('PATCH', "/users/{$this->member->id}", ['email' => $this->admin->email])->assertStatus(422);
        $this->asAdmin('PATCH', "/users/{$this->member->id}", [])->assertStatus(422);

        $new = 'renamed-' . uniqid() . '@example.com';
        $this->asAdmin('PATCH', "/users/{$this->member->id}", ['first_name' => ' Edna ', 'email' => strtoupper($new)])->assertOk()
            ->assertJsonPath('data.first_name', 'Edna')->assertJsonPath('data.email', $new);

        $log = $this->newAudit()->where('action', 'user.update')->where('target_id', $this->member->id)->sole();
        $this->assertSame($this->admin->id, (int) $log->admin_user_id);
        $this->assertSame(['first_name' => 'Member', 'email' => $old], $log->before);
        $this->assertSame(['first_name' => 'Edna', 'email' => $new], $log->after);
        $this->assertSame('local', $log->client_environment);
        $this->assertSame('testing', $log->server_environment);
    }

    public function test_disable_revokes_tokens_blocks_login_and_enable_restores(): void
    {
        if (!\Laravel\Passport\Passport::personalAccessClient()->exists()) {
            app(\Laravel\Passport\ClientRepository::class)->createPersonalAccessClient(null, 'test personal', 'http://localhost');
        }
        $this->member->createToken('test');
        $this->asAdmin('POST', "/users/{$this->member->id}/status", ['status' => 'disabled'])->assertOk()->assertJsonPath('data.status', 'disabled');
        $this->assertSame(StatusEnum::INACTIVE, (int) $this->member->fresh()->status);
        $this->assertSame(0, $this->member->tokens()->where('revoked', false)->count());

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['email' => $this->member->email, 'password' => 'Password1'])->assertJsonPath('status', false);

        $log = $this->newAudit()->where('action', 'user.disable')->sole();
        $this->assertSame(['status' => 'active'], $log->before);
        $this->assertSame('disabled', $log->after['status']);

        $this->asAdmin('POST', "/users/{$this->member->id}/status", ['status' => 'active'])->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame(1, $this->newAudit()->where('action', 'user.enable')->count());
    }

    public function test_admin_cannot_disable_self(): void
    {
        $this->asAdmin('POST', "/users/{$this->admin->id}/status", ['status' => 'disabled'])->assertStatus(422);
        $this->asAdmin('POST', "/users/{$this->member->id}/status", ['status' => 'banana'])->assertStatus(422);
        $this->assertSame(StatusEnum::ACTIVE, (int) $this->admin->fresh()->status);
    }

    public function test_password_reset_link_works_with_the_regular_reset_page_and_is_not_logged(): void
    {
        $r = $this->asAdmin('POST', "/users/{$this->member->id}/password-reset-link", ['send_email' => false])->assertOk()
            ->assertJsonPath('data.emailed', false);
        $url = $r->json('data.url');
        $this->assertStringStartsWith('http://client.test/reset-password?token=', $url);
        $token = substr($url, strpos($url, 'token=') + 6);
        $this->assertSame(1, UserResetPassword::where('token', $token)->where('status', StatusEnum::PENDING)->count());

        $log = $this->newAudit()->where('action', 'user.password_reset_link')->sole();
        $this->assertStringNotContainsString($token, json_encode([$log->before, $log->after]));

        // the regular reset endpoint (guest-only) accepts the admin-made token
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/reset-password', ['token' => $token, 'password' => 'NewPassw0rd!', 'password_confirmation' => 'NewPassw0rd!'])
            ->assertOk();
    }

    // ───────────── event mutations ─────────────

    public function test_feature_toggles_write_the_real_entitlement_rows_and_audit(): void
    {
        $this->asAdmin('PATCH', "/events/{$this->event->id}/features", [])->assertStatus(422);
        $this->asAdmin('PATCH', "/events/{$this->event->id}/features", ['seating_addon' => true, 'messaging_pro' => true])->assertOk()
            ->assertJsonPath('data.features.seating.addon_unlocked', true)
            ->assertJsonPath('data.features.messaging.pro_addon', true);

        $this->assertNotNull(EventEntitlement::where('event_id', $this->event->id)->value('seating_unlocked_at'));
        $this->assertTrue((bool) EventWhatsAppSetting::where('event_id', $this->event->id)->value('pro_addon'));
        $log = $this->newAudit()->where('action', 'event.features')->sole();
        $this->assertSame(['seating_addon' => false, 'messaging_pro' => false], $log->before);
        $this->assertSame(['seating_addon' => true, 'messaging_pro' => true], $log->after);

        $this->asAdmin('PATCH', "/events/{$this->event->id}/features", ['seating_addon' => false])->assertOk()
            ->assertJsonPath('data.features.seating.addon_unlocked', false);
        $this->assertNull(EventEntitlement::where('event_id', $this->event->id)->value('seating_unlocked_at'));
    }

    public function test_archive_keeps_files_and_unarchive_restores_previous_status(): void
    {
        $this->asAdmin('POST', "/events/{$this->event->id}/archive")->assertOk()->assertJsonPath('data.event.archived', true);
        $this->assertSame(StatusEnum::INACTIVE, (int) $this->event->fresh()->status);
        $this->asAdmin('POST', "/events/{$this->event->id}/archive")->assertStatus(409);

        $this->asAdmin('POST', "/events/{$this->event->id}/unarchive")->assertOk()->assertJsonPath('data.event.status', 'active');
        $this->assertSame(StatusEnum::ACTIVE, (int) $this->event->fresh()->status);
        $this->assertSame(['event.archive', 'event.unarchive'], $this->newAudit()->where('target_type', 'event')->where('target_id', $this->event->id)->orderBy('id')->pluck('action')->all());
        $this->asAdmin('POST', "/events/{$this->event->id}/unarchive")->assertStatus(409);
    }

    public function test_protected_event_cannot_be_changed(): void
    {
        config(['admin.protected_event_ids' => [$this->event->id]]);
        $this->asAdmin('POST', "/events/{$this->event->id}/archive")->assertStatus(423);
        $this->asAdmin('PATCH', "/events/{$this->event->id}/features", ['seating_addon' => true])->assertStatus(423);
        $this->asAdmin('GET', "/events/{$this->event->id}")->assertOk()->assertJsonPath('data.event.protected', true);
        $this->assertSame(StatusEnum::ACTIVE, (int) $this->event->fresh()->status);
        $this->assertSame(0, $this->newAudit()->count());
    }

    public function test_audit_log_endpoint_lists_actions(): void
    {
        $this->asAdmin('POST', "/events/{$this->event->id}/archive")->assertOk();
        $this->asAdmin('GET', "/audit-logs?target_type=event&target_id={$this->event->id}")->assertOk()
            ->assertJsonPath('data.items.0.action', 'event.archive')
            ->assertJsonPath('data.items.0.admin.email', $this->admin->email);
    }
}
