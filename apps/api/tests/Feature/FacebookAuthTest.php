<?php

namespace Tests\Feature;

use Mockery;
use Tests\TestCase;
use App\Models\User;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use App\Services\Enums\AuthProviderEnum;
use App\Services\Auth\FacebookAuthService;

class FacebookAuthTest extends TestCase
{
    private array $createdUserIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://server.snapshare-live.com',
            'app.client_url' => 'http://localhost:8080',
            'facebook.allowed_redirect_origins' => ['http://localhost:8080'],
            'facebook.auth_code_ttl' => 60,
            'facebook.state_ttl' => 600,
            'facebook.email_completion_ttl' => 900,
            'services.facebook.client_id' => 'test-fb-app-id',
            'services.facebook.client_secret' => 'test-fb-app-secret',
            'services.facebook.redirect' => 'https://server.snapshare-live.com/api/auth/facebook/callback',
        ]);
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdUserIds)) {
            User::withTrashed()->whereIn('id', $this->createdUserIds)->forceDelete();
        }
        Mockery::close();
        parent::tearDown();
    }

    private function makeState(string $redirect = 'http://localhost:8080/auth/facebook/callback', ?string $postLogin = null): string
    {
        return Crypt::encryptString(json_encode([
            'redirect' => $redirect,
            'post_login_redirect' => $postLogin,
            'nonce' => 'nonce-' . uniqid(),
            'exp' => now()->addMinutes(5)->timestamp,
        ]));
    }

    private function mockSocialiteUser(string $id, ?string $email, string $firstName = 'Dana', string $lastName = 'Cohen'): void
    {
        $socialUser = new SocialiteUser();
        $socialUser->id = $id;
        $socialUser->email = $email;
        $socialUser->name = trim($firstName . ' ' . $lastName);
        $socialUser->user = array_filter([
            'id' => $id,
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'name' => trim($firstName . ' ' . $lastName),
        ], fn ($v) => $v !== null);

        $provider = Mockery::mock();
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('fields')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($socialUser);

        Socialite::shouldReceive('driver')->with('facebook')->andReturn($provider);
    }

    private function makeSignedRequest(array $payload, string $secret): string
    {
        $encodedPayload = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $encodedPayload, $secret, true);
        $encodedSig = rtrim(strtr(base64_encode($sig), '+/', '-_'), '=');

        return $encodedSig . '.' . $encodedPayload;
    }

    public function test_facebook_redirect_rejects_invalid_redirect_origin(): void
    {
        $response = $this->getJson(
            '/api/auth/facebook/redirect?redirect=' . urlencode('https://evil.com/auth/facebook/callback')
        );

        $response->assertStatus(400);
    }

    public function test_facebook_redirect_allows_configured_origin(): void
    {
        $response = $this->get(
            '/api/auth/facebook/redirect?redirect=' . urlencode('http://localhost:8080/auth/facebook/callback')
        );

        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString('facebook.com', $location);
        $this->assertStringContainsString('state=', $location);
    }

    public function test_facebook_callback_creates_new_user_and_exchanges_code(): void
    {
        Mail::fake();
        $fbId = 'fb-new-' . uniqid();
        $email = 'fb-new-' . uniqid() . '@example.com';
        $this->mockSocialiteUser($fbId, $email, 'Dana', 'Levi');

        $state = $this->makeState('http://localhost:8080/auth/facebook/callback', '/event');
        $response = $this->get('/api/auth/facebook/callback?code=fb-oauth-code&state=' . urlencode($state));

        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertArrayHasKey('code', $query);
        $this->assertSame('/event', $query['post_login_redirect'] ?? null);

        $user = User::where('facebook_id', $fbId)->first();
        $this->assertNotNull($user);
        $this->createdUserIds[] = $user->id;
        $this->assertSame($email, $user->email);
        $this->assertSame(AuthProviderEnum::FACEBOOK, $user->auth_provider);
        $this->assertSame(StatusEnum::ACTIVE, (int) $user->status);
        $this->assertTrue($user->isFacebookOnly());

        $exchange = $this->postJson('/api/auth/facebook/callback', ['code' => $query['code']]);
        $exchange->assertStatus(200);
        $exchange->assertJsonPath('data.user.email', $email);
        $exchange->assertJsonPath('data.user.token', fn ($token) => is_string($token) && $token !== '');
    }

    public function test_facebook_callback_links_existing_email_and_activates_pending_user(): void
    {
        $email = 'fb-link-' . uniqid() . '@example.com';
        $user = new User();
        $user->role_id = RoleEnum::USER_ID;
        $user->first_name = 'Existing';
        $user->last_name = 'User';
        $user->email = $email;
        $user->password = 'Password1';
        $user->status = StatusEnum::PENDING;
        $user->save();
        $this->createdUserIds[] = $user->id;

        $fbId = 'fb-link-' . uniqid();
        $this->mockSocialiteUser($fbId, $email);

        $state = $this->makeState();
        $response = $this->get('/api/auth/facebook/callback?code=fb-oauth-code&state=' . urlencode($state));
        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertArrayHasKey('code', $query);

        $user->refresh();
        $this->assertSame($fbId, $user->facebook_id);
        $this->assertSame(StatusEnum::ACTIVE, (int) $user->status);
        $this->assertFalse($user->isFacebookOnly());
    }

    public function test_facebook_callback_rejects_conflicting_facebook_id_for_email(): void
    {
        $email = 'fb-conflict-' . uniqid() . '@example.com';
        $user = new User();
        $user->role_id = RoleEnum::USER_ID;
        $user->first_name = 'Conflict';
        $user->last_name = 'User';
        $user->email = $email;
        $user->facebook_id = 'fb-original-' . uniqid();
        $user->auth_provider = AuthProviderEnum::FACEBOOK;
        $user->password = null;
        $user->status = StatusEnum::ACTIVE;
        $user->save();
        $this->createdUserIds[] = $user->id;

        $this->mockSocialiteUser('fb-other-' . uniqid(), $email);

        $state = $this->makeState();
        $response = $this->get('/api/auth/facebook/callback?code=fb-oauth-code&state=' . urlencode($state));
        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('account_conflict', $query['error'] ?? null);
    }

    public function test_facebook_callback_handles_user_cancel(): void
    {
        $state = $this->makeState();
        $response = $this->get('/api/auth/facebook/callback?error=access_denied&state=' . urlencode($state));

        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('access_denied', $query['error'] ?? null);
    }

    public function test_facebook_callback_handles_blocked_inactive_user(): void
    {
        $email = 'fb-blocked-' . uniqid() . '@example.com';
        $fbId = 'fb-blocked-' . uniqid();
        $user = new User();
        $user->role_id = RoleEnum::USER_ID;
        $user->first_name = 'Blocked';
        $user->last_name = 'User';
        $user->email = $email;
        $user->facebook_id = $fbId;
        $user->auth_provider = AuthProviderEnum::FACEBOOK;
        $user->password = null;
        $user->status = StatusEnum::INACTIVE;
        $user->save();
        $this->createdUserIds[] = $user->id;

        $this->mockSocialiteUser($fbId, $email);

        $state = $this->makeState();
        $response = $this->get('/api/auth/facebook/callback?code=fb-oauth-code&state=' . urlencode($state));
        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('account_blocked', $query['error'] ?? null);
    }

    public function test_facebook_callback_missing_email_and_verification_flow(): void
    {
        Mail::fake();
        $fbId = 'fb-noemail-' . uniqid();
        $this->mockSocialiteUser($fbId, null, 'NoEmail', 'User');

        $state = $this->makeState();
        $response = $this->get('/api/auth/facebook/callback?code=fb-oauth-code&state=' . urlencode($state));
        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('email_required', $query['error'] ?? null);
        $this->assertNotEmpty($query['pending_token'] ?? '');

        $email = 'fb-verified-' . uniqid() . '@example.com';
        $complete = $this->postJson('/api/auth/facebook/complete-email', [
            'pending_token' => $query['pending_token'],
            'email' => $email,
        ]);
        $complete->assertStatus(200);

        // Extract verify_token from Cache or verify directly by checking pending token is consumed
        $this->assertNull(Cache::get('facebook_email_pending:' . $query['pending_token']));

        // Simulate verification completion with a valid verify token
        $verifyToken = 'verify-' . uniqid();
        Cache::put('facebook_email_verify:' . $verifyToken, [
            'facebook_id' => $fbId,
            'first_name' => 'NoEmail',
            'last_name' => 'User',
            'email' => $email,
            'post_login_redirect' => null,
        ], 60);

        $verify = $this->postJson('/api/auth/facebook/verify-email', [
            'verify_token' => $verifyToken,
        ]);
        $verify->assertStatus(200);
        $verify->assertJsonPath('data.user.email', $email);
        $verify->assertJsonPath('data.user.token', fn ($token) => is_string($token) && $token !== '');

        $created = User::where('facebook_id', $fbId)->first();
        $this->assertNotNull($created);
        $this->createdUserIds[] = $created->id;

        // Reusing verify token must fail
        $this->postJson('/api/auth/facebook/verify-email', [
            'verify_token' => $verifyToken,
        ])->assertStatus(401);
    }

    public function test_facebook_exchange_rejects_invalid_and_reused_code(): void
    {
        $this->postJson('/api/auth/facebook/callback', [
            'code' => 'invalid-code',
        ])->assertStatus(401);

        $user = new User();
        $user->role_id = RoleEnum::USER_ID;
        $user->first_name = 'Exchange';
        $user->last_name = 'User';
        $user->email = 'fb-exchange-' . uniqid() . '@example.com';
        $user->password = 'Password1';
        $user->status = StatusEnum::ACTIVE;
        $user->save();
        $this->createdUserIds[] = $user->id;

        $code = 'reusable-fb-code-' . uniqid();
        Cache::put('facebook_auth_code:' . $code, $user->id, 60);

        $this->postJson('/api/auth/facebook/callback', ['code' => $code])->assertStatus(200);
        $this->postJson('/api/auth/facebook/callback', ['code' => $code])->assertStatus(401);
    }

    public function test_forgot_password_gives_generic_reply_for_facebook_only_user(): void
    {
        $user = new User();
        $user->role_id = RoleEnum::USER_ID;
        $user->first_name = 'Facebook';
        $user->last_name = 'Only';
        $user->email = 'fb-only-' . uniqid() . '@example.com';
        $user->facebook_id = 'fb-only-' . uniqid();
        $user->auth_provider = AuthProviderEnum::FACEBOOK;
        $user->password = null;
        $user->status = StatusEnum::ACTIVE;
        $user->save();
        $this->createdUserIds[] = $user->id;

        $response = $this->postJson('/api/auth/forgot-password', [
            'email' => $user->email,
        ]);

        // Same generic reply as an unknown email (no account enumeration), and no reset link is created.
        $response->assertOk();
        $unknown = $this->postJson('/api/auth/forgot-password', [
            'email' => 'nobody-' . uniqid() . '@example.com',
        ]);
        $unknown->assertOk();
        $this->assertSame($unknown->json('message'), $response->json('message'));
        $this->assertSame(0, \App\Models\UserResetPassword::where('email', $user->email)->count());
    }

    public function test_facebook_data_deletion_valid_signed_request_unlinks_user(): void
    {
        $fbId = 'fb-del-' . uniqid();
        $user = new User();
        $user->role_id = RoleEnum::USER_ID;
        $user->first_name = 'Delete';
        $user->last_name = 'Me';
        $user->email = 'fb-del-' . uniqid() . '@example.com';
        $user->facebook_id = $fbId;
        $user->auth_provider = AuthProviderEnum::FACEBOOK;
        $user->password = null;
        $user->status = StatusEnum::ACTIVE;
        $user->save();
        $this->createdUserIds[] = $user->id;

        $signedRequest = $this->makeSignedRequest([
            'algorithm' => 'HMAC-SHA256',
            'user_id' => $fbId,
            'issued_at' => time(),
        ], 'test-fb-app-secret');

        $response = $this->postJson('/webhooks/facebook/data-deletion', [
            'signed_request' => $signedRequest,
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure(['url', 'confirmation_code']);
        $code = (string) $response->json('confirmation_code');
        $this->assertStringStartsWith('fb_del_', $code);

        $user->refresh();
        $this->assertNull($user->facebook_id);

        $statusRes = $this->getJson('/webhooks/facebook/data-deletion?code=' . urlencode($code));
        $statusRes->assertStatus(200);
        $statusRes->assertJsonPath('status', 'completed');
    }

    public function test_facebook_data_deletion_rejects_invalid_signed_request(): void
    {
        $badSigned = $this->makeSignedRequest([
            'algorithm' => 'HMAC-SHA256',
            'user_id' => '12345',
        ], 'wrong-secret');

        $this->postJson('/webhooks/facebook/data-deletion', [
            'signed_request' => $badSigned,
        ])->assertStatus(400);

        $this->postJson('/webhooks/facebook/data-deletion', [
            'signed_request' => 'not-a-valid-format',
        ])->assertStatus(400);
    }

    public function test_validate_redirect_origin_allows_and_rejects(): void
    {
        $service = app(FacebookAuthService::class);
        $service->validateRedirectOrigin('http://localhost:8080/auth/facebook/callback');
        $this->assertTrue(true);

        $this->expectException(\Exception::class);
        $service->validateRedirectOrigin('https://evil.com/auth/facebook/callback');
    }
}
