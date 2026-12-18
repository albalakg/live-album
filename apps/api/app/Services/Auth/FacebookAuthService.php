<?php

namespace App\Services\Auth;

use Exception;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Http\Response;
use App\Services\Enums\RoleEnum;
use App\Services\Enums\StatusEnum;
use App\Services\Enums\MessagesEnum;
use App\Services\Users\LoginService;
use App\Services\Helpers\MailService;
use App\Services\Users\UserService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Crypt;
use App\Services\Enums\AuthProviderEnum;
use Laravel\Socialite\Facades\Socialite;
use App\Services\Helpers\MaintenanceService;

class FacebookAuthService
{
    private const CACHE_PREFIX = 'facebook_auth_code:';
    private const EMAIL_PENDING_PREFIX = 'facebook_email_pending:';
    private const EMAIL_VERIFY_PREFIX = 'facebook_email_verify:';
    private const DATA_DELETION_PREFIX = 'facebook_data_deletion:';

    public function redirectToFacebook(string $feRedirect, ?string $postLoginRedirect)
    {
        $this->validateRedirectOrigin($feRedirect);

        $state = Crypt::encryptString(json_encode([
            'redirect' => $feRedirect,
            'post_login_redirect' => $postLoginRedirect,
            'nonce' => Str::random(40),
            'exp' => now()->addSeconds(config('facebook.state_ttl', 600))->timestamp,
        ]));

        return Socialite::driver('facebook')
            ->stateless()
            ->scopes(['email'])
            ->fields(['id', 'name', 'first_name', 'last_name', 'email'])
            ->with(['state' => $state])
            ->redirect();
    }

    public function handleCallback(?string $facebookCode, ?string $state, ?string $oauthError): string
    {
        $stateData = $this->parseState($state);
        $feRedirect = $stateData['redirect'] ?? $this->defaultFeRedirect();
        $postLoginRedirect = $stateData['post_login_redirect'] ?? null;

        if ($oauthError || !$facebookCode) {
            return $this->buildFeRedirectUrl($feRedirect, ['error' => 'access_denied'], $postLoginRedirect);
        }

        try {
            $driver = Socialite::driver('facebook')->stateless();
            if (method_exists($driver, 'fields')) {
                $driver = $driver->fields(['id', 'name', 'first_name', 'last_name', 'email']);
            }
            $facebookUser = $driver->user();

            $facebookId = (string) $facebookUser->getId();
            $email = $facebookUser->getEmail();
            [$firstName, $lastName] = $this->extractNames($facebookUser);

            // Returning user already linked by facebook_id — works even if Facebook omits email.
            $existingByFacebookId = User::where('facebook_id', $facebookId)->first();
            if ($existingByFacebookId) {
                $this->assertUserCanLogin($existingByFacebookId);

                return $this->issueCodeRedirect($existingByFacebookId, $feRedirect, $postLoginRedirect);
            }

            if (!$email) {
                $pendingToken = Str::random(64);
                Cache::put(
                    self::EMAIL_PENDING_PREFIX . $pendingToken,
                    [
                        'facebook_id' => $facebookId,
                        'first_name' => $firstName,
                        'last_name' => $lastName,
                        'fe_redirect' => $feRedirect,
                        'post_login_redirect' => $postLoginRedirect,
                    ],
                    config('facebook.email_completion_ttl', 900)
                );

                return $this->buildFeRedirectUrl(
                    $feRedirect,
                    ['error' => 'email_required', 'pending_token' => $pendingToken],
                    $postLoginRedirect
                );
            }

            $user = $this->resolveUserByEmail($facebookId, $email, $firstName, $lastName);
            $this->assertUserCanLogin($user);

            return $this->issueCodeRedirect($user, $feRedirect, $postLoginRedirect);
        } catch (Exception $ex) {
            Log::warning('Facebook OAuth callback failed', [
                'message' => $ex->getMessage(),
                'fe_redirect' => $feRedirect,
            ]);

            $errorCode = match ($ex->getMessage()) {
                MessagesEnum::FACEBOOK_ACCOUNT_CONFLICT => 'account_conflict',
                MessagesEnum::USER_LOGIN_UNAUTHORIZED,
                MessagesEnum::MAINTENANCE_VALIDATION => 'account_blocked',
                default => 'access_denied',
            };

            return $this->buildFeRedirectUrl($feRedirect, ['error' => $errorCode], $postLoginRedirect);
        }
    }

    public function exchangeCode(string $code): object
    {
        $userId = Cache::pull(self::CACHE_PREFIX . $code);

        if (!$userId) {
            Log::warning('Facebook auth code exchange failed: code missing or already used', [
                'code_prefix' => substr($code, 0, 8),
            ]);

            throw new Exception(MessagesEnum::FACEBOOK_AUTH_CODE_INVALID, Response::HTTP_UNAUTHORIZED);
        }

        $user = User::find($userId);

        if (!$user) {
            throw new Exception(MessagesEnum::USER_NOT_FOUND, Response::HTTP_UNAUTHORIZED);
        }

        return (new LoginService())->buildResponseForUser($user)->getResponse();
    }

    public function requestEmailVerification(string $pendingToken, string $email): array
    {
        $pending = Cache::get(self::EMAIL_PENDING_PREFIX . $pendingToken);

        if (!$pending || empty($pending['facebook_id'])) {
            throw new Exception(MessagesEnum::FACEBOOK_EMAIL_TOKEN_INVALID, Response::HTTP_UNAUTHORIZED);
        }

        $normalizedEmail = strtolower(trim($email));
        $facebookId = (string) $pending['facebook_id'];

        $existingUser = User::where('email', $normalizedEmail)->first();
        if ($existingUser && $existingUser->facebook_id && $existingUser->facebook_id !== $facebookId) {
            throw new Exception(MessagesEnum::FACEBOOK_ACCOUNT_CONFLICT, Response::HTTP_CONFLICT);
        }

        $verifyToken = Str::random(64);
        $ttl = (int) config('facebook.email_completion_ttl', 900);

        Cache::put(
            self::EMAIL_VERIFY_PREFIX . $verifyToken,
            [
                'facebook_id' => $facebookId,
                'first_name' => $pending['first_name'] ?? '',
                'last_name' => $pending['last_name'] ?? '',
                'email' => $normalizedEmail,
                'post_login_redirect' => $pending['post_login_redirect'] ?? null,
            ],
            $ttl
        );

        Cache::forget(self::EMAIL_PENDING_PREFIX . $pendingToken);

        $feRedirect = $pending['fe_redirect'] ?? $this->defaultFeRedirect();
        $verifyUrl = $this->buildFeRedirectUrl(
            $feRedirect,
            ['verify_token' => $verifyToken],
            $pending['post_login_redirect'] ?? null
        );

        $firstName = $pending['first_name'] ?: '';
        $greeting = $firstName ? "היי {$firstName}," : 'היי,';
        $body = "{$greeting}

כדי להשלים את ההתחברות שלך ל-SnapShare עם Facebook, לחץ על הקישור הבא:
{$verifyUrl}

הקישור תקף ל-15 דקות. אם לא ביקשת להתחבר, אפשר להתעלם מהודעה זו.";

        Mail::raw($body, function ($message) use ($normalizedEmail) {
            $message->to($normalizedEmail)
                ->subject('אימות כתובת מייל להשלמת ההתחברות ל-SnapShare');
        });

        return [
            'email' => $normalizedEmail,
            'message' => MessagesEnum::FACEBOOK_EMAIL_VERIFICATION_SENT,
        ];
    }

    public function verifyEmailCompletion(string $verifyToken): object
    {
        $payload = Cache::pull(self::EMAIL_VERIFY_PREFIX . $verifyToken);

        if (!$payload || empty($payload['facebook_id']) || empty($payload['email'])) {
            throw new Exception(MessagesEnum::FACEBOOK_EMAIL_TOKEN_INVALID, Response::HTTP_UNAUTHORIZED);
        }

        $user = $this->resolveUserByEmail(
            (string) $payload['facebook_id'],
            (string) $payload['email'],
            (string) ($payload['first_name'] ?? ''),
            (string) ($payload['last_name'] ?? '')
        );

        $this->assertUserCanLogin($user);

        return (new LoginService())->buildResponseForUser($user)->getResponse();
    }

    public function handleDataDeletionRequest(string $signedRequest): array
    {
        $payload = $this->parseSignedRequest($signedRequest);
        $facebookUserId = (string) ($payload['user_id'] ?? '');

        if ($facebookUserId === '') {
            throw new Exception('Missing user_id in signed_request', Response::HTTP_BAD_REQUEST);
        }

        $users = User::withTrashed()->where('facebook_id', $facebookUserId)->get();
        foreach ($users as $user) {
            $user->facebook_id = null;
            $user->save();
        }

        $confirmationCode = 'fb_del_' . Str::random(24);
        Cache::put(
            self::DATA_DELETION_PREFIX . $confirmationCode,
            [
                'status' => 'completed',
                'unlinked_count' => $users->count(),
                'processed_at' => now()->toIso8601String(),
            ],
            now()->addDays(30)
        );

        $statusUrl = rtrim(config('app.url'), '/') . '/webhooks/facebook/data-deletion?code=' . urlencode($confirmationCode);

        return [
            'url' => $statusUrl,
            'confirmation_code' => $confirmationCode,
        ];
    }

    public function getDataDeletionStatus(string $confirmationCode): ?array
    {
        $record = Cache::get(self::DATA_DELETION_PREFIX . $confirmationCode);

        return is_array($record) ? $record : null;
    }

    public function parseSignedRequest(string $signedRequest): array
    {
        $secret = (string) config('services.facebook.client_secret', '');
        if ($secret === '') {
            throw new Exception('Facebook client secret is not configured', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $parts = explode('.', $signedRequest, 2);
        if (count($parts) !== 2) {
            throw new Exception('Invalid signed_request format', Response::HTTP_BAD_REQUEST);
        }

        [$encodedSig, $encodedPayload] = $parts;
        $sig = $this->base64UrlDecode($encodedSig);
        $rawPayload = $this->base64UrlDecode($encodedPayload);

        if ($sig === false || $rawPayload === false) {
            throw new Exception('Invalid signed_request encoding', Response::HTTP_BAD_REQUEST);
        }

        $data = json_decode($rawPayload, true);
        if (!is_array($data)) {
            throw new Exception('Invalid signed_request payload', Response::HTTP_BAD_REQUEST);
        }

        if (strtoupper((string) ($data['algorithm'] ?? '')) !== 'HMAC-SHA256') {
            throw new Exception('Unsupported signed_request algorithm', Response::HTTP_BAD_REQUEST);
        }

        $expectedSig = hash_hmac('sha256', $encodedPayload, $secret, true);
        if (!hash_equals($expectedSig, $sig)) {
            throw new Exception('Invalid signed_request signature', Response::HTTP_BAD_REQUEST);
        }

        return $data;
    }

    public function validateRedirectOrigin(string $url): void
    {
        $origin = $this->parseOrigin($url);
        $allowed = config('facebook.allowed_redirect_origins', []);

        foreach ($allowed as $allowedOrigin) {
            if ($origin === rtrim($allowedOrigin, '/')) {
                return;
            }
        }

        throw new Exception(MessagesEnum::FACEBOOK_AUTH_INVALID_REDIRECT, Response::HTTP_BAD_REQUEST);
    }

    private function issueCodeRedirect(User $user, string $feRedirect, ?string $postLoginRedirect): string
    {
        $authCode = Str::random(64);
        Cache::put(self::CACHE_PREFIX . $authCode, $user->id, config('facebook.auth_code_ttl', 120));

        return $this->buildFeRedirectUrl($feRedirect, ['code' => $authCode], $postLoginRedirect);
    }

    private function resolveUserByEmail(string $facebookId, string $email, string $firstName, string $lastName): User
    {
        $user = User::where('facebook_id', $facebookId)->first();
        if ($user) {
            return $user;
        }

        $user = User::where('email', $email)->first();
        if ($user) {
            if ($user->facebook_id && $user->facebook_id !== $facebookId) {
                throw new Exception(MessagesEnum::FACEBOOK_ACCOUNT_CONFLICT, Response::HTTP_CONFLICT);
            }

            $user->facebook_id = $facebookId;
            if ($user->isPending()) {
                $user->status = StatusEnum::ACTIVE;
            }
            $user->save();

            return $user;
        }

        $user = new User();
        $user->role_id = RoleEnum::USER_ID;
        $user->first_name = $firstName;
        $user->last_name = $lastName;
        $user->email = $email;
        $user->facebook_id = $facebookId;
        $user->auth_provider = AuthProviderEnum::FACEBOOK;
        $user->password = null;
        $user->status = StatusEnum::ACTIVE;
        $user->save();

        (new UserService(new MailService()))->notifyAdminOfSignup($user, 'Facebook');

        return $user;
    }

    private function extractNames($facebookUser): array
    {
        $raw = is_array($facebookUser->user ?? null) ? $facebookUser->user : [];
        $first = trim((string) ($raw['first_name'] ?? ''));
        $last = trim((string) ($raw['last_name'] ?? ''));

        if ($first === '' && $last === '') {
            $full = trim((string) ($facebookUser->getName() ?? ''));
            if ($full !== '') {
                $parts = preg_split('/\s+/', $full, 2);
                $first = $parts[0] ?? '';
                $last = $parts[1] ?? '';
            }
        }

        return [$first, $last];
    }

    private function assertUserCanLogin(User $user): void
    {
        if (!$user->isActive()) {
            throw new Exception(MessagesEnum::USER_LOGIN_UNAUTHORIZED, Response::HTTP_UNAUTHORIZED);
        }

        if (MaintenanceService::isActive() && !$user->isAdmin()) {
            throw new Exception(MessagesEnum::MAINTENANCE_VALIDATION, Response::HTTP_UNAUTHORIZED);
        }
    }

    private function parseState(?string $state): array
    {
        if (!$state) {
            return [];
        }

        try {
            $payload = json_decode(Crypt::decryptString($state), true);

            if (!$payload || !isset($payload['exp']) || $payload['exp'] < now()->timestamp) {
                throw new Exception(MessagesEnum::FACEBOOK_AUTH_STATE_INVALID);
            }

            if (isset($payload['redirect'])) {
                $this->validateRedirectOrigin($payload['redirect']);
            }

            return $payload;
        } catch (Exception $ex) {
            if ($ex->getMessage() === MessagesEnum::FACEBOOK_AUTH_INVALID_REDIRECT) {
                throw $ex;
            }

            throw new Exception(MessagesEnum::FACEBOOK_AUTH_STATE_INVALID);
        }
    }

    private function parseOrigin(string $url): string
    {
        $parts = parse_url($url);

        if (!$parts || !isset($parts['scheme'], $parts['host'])) {
            throw new Exception(MessagesEnum::FACEBOOK_AUTH_INVALID_REDIRECT, Response::HTTP_BAD_REQUEST);
        }

        $origin = $parts['scheme'] . '://' . $parts['host'];

        if (isset($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }

        return $origin;
    }

    private function buildFeRedirectUrl(string $feRedirect, array $params, ?string $postLoginRedirect): string
    {
        if ($postLoginRedirect) {
            $params['post_login_redirect'] = $postLoginRedirect;
        }

        $separator = str_contains($feRedirect, '?') ? '&' : '?';

        return $feRedirect . $separator . http_build_query($params);
    }

    private function defaultFeRedirect(): string
    {
        return rtrim(config('app.client_url'), '/') . '/auth/facebook/callback';
    }

    private function base64UrlDecode(string $input): string|false
    {
        $remainder = strlen($input) % 4;
        if ($remainder) {
            $input .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($input, '-_', '+/'), true);
    }
}
