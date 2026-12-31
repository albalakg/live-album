<?php

namespace App\Services\Gifts;

use App\Exceptions\GiftHttpException;
use App\Models\Event;
use App\Models\EventGiftSetting;
use App\Models\EventHub;
use App\Models\GiftPayment;
use App\Models\GiftPaymentEvent;
use App\Services\Events\EventService;
use App\Services\Users\UserService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class GiftPaymentService
{
    public function __construct(
        private ?EventService $events = null,
        private ?GiftSettingsService $settings = null,
    ) {
        $this->events ??= new EventService(new UserService());
        $this->settings ??= new GiftSettingsService($this->events);
    }

    public function createFromSlug(string $slug, array $data, string $ip): array
    {
        $this->settings->assertPaymentsEnabled();
        $hub = EventHub::where('slug', strtolower(trim($slug)))->first();
        if (!$hub || !$hub->is_published) {
            throw new GiftHttpException('Not found', 404);
        }
        $this->hitCreateLimits($ip, (int) $hub->event_id);

        $giftSettings = $this->settings->forEvent((int) $hub->event_id);
        if ($giftSettings->mode !== GiftLink::MODE_PAYMENTS) {
            throw new GiftHttpException('Not found', 404);
        }

        $amount = (int) ($data['gift_amount'] ?? 0);
        $this->assertAmount($amount, $giftSettings);

        $fee = $this->feeAmount($amount, $giftSettings);
        $guestPaysFee = $giftSettings->fee_payer === 'guest';
        $total = $guestPaysFee ? $amount + $fee : $amount;

        $name = trim((string) ($data['payer_name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            throw new GiftHttpException('נא למלא שם.', 422);
        }

        $payment = GiftPayment::create([
            'public_id' => (string) Str::ulid(),
            'event_id' => $hub->event_id,
            'guest_id' => isset($data['guest_id']) ? (int) $data['guest_id'] : null,
            'payer_name' => $name,
            'payer_contact' => $this->clip($data['payer_contact'] ?? null, 190),
            'blessing' => $this->clip($data['blessing'] ?? null, 500),
            'gift_amount' => $amount,
            'fee_amount' => $fee,
            'total_amount' => $total,
            'currency' => config('gifts.currency', 'ILS'),
            'provider' => GiftPaymentDriverFactory::make()->name(),
            'status' => 'pending',
        ]);

        $driver = GiftPaymentDriverFactory::make();
        $page = $driver->createPaymentPage($payment);
        $payment->provider_page_id = $page['page_id'];
        $payment->save();
        $this->log($payment, 'created', ['page_id' => $page['page_id'], 'total_amount' => $total]);

        return [
            'public_id' => $payment->public_id,
            'redirect_url' => $page['redirect_url'],
            'gift_amount' => $payment->gift_amount,
            'fee_amount' => $payment->fee_amount,
            'total_amount' => $payment->total_amount,
            'fee_payer' => $giftSettings->fee_payer,
            'currency' => $payment->currency,
        ];
    }

    public function handleCallback(string $rawBody, ?string $signature): array
    {
        $this->settings->assertPaymentsEnabled();
        $driver = GiftPaymentDriverFactory::make();
        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded)) {
            throw new GiftHttpException('Invalid callback', 400);
        }

        $publicId = (string) ($decoded['payment_id'] ?? '');
        $payment = GiftPayment::where('public_id', $publicId)->first();
        if (!$payment) {
            throw new GiftHttpException('Not found', 404);
        }

        return DB::transaction(function () use ($payment, $driver, $rawBody, $signature, $decoded) {
            /** @var GiftPayment $locked */
            $locked = GiftPayment::where('id', $payment->id)->lockForUpdate()->firstOrFail();
            $this->log($locked, 'callback', $this->sanitize($decoded));

            if (!$driver->verifyCallback($rawBody, $signature)) {
                $this->flag($locked, 'invalid_signature');
                $this->log($locked, 'signature_rejected', ['payment_id' => $locked->public_id]);
                throw new GiftHttpException('Invalid signature', 401);
            }

            if ($locked->status === 'paid') {
                $this->log($locked, 'duplicate_callback', ['status' => 'paid']);

                return $this->publicPayment($locked);
            }

            $remote = $driver->fetchTransaction($locked, $decoded);
            $mismatch = $this->mismatchReason($locked, $decoded, $remote);
            if ($mismatch !== null) {
                $this->flag($locked, $mismatch);
                $this->log($locked, 'mismatch', ['reason' => $mismatch]);

                return $this->publicPayment($locked);
            }

            if (($remote['status'] ?? '') !== 'paid' || (($decoded['status'] ?? '') !== 'paid')) {
                $locked->status = 'failed';
                $locked->save();
                $this->log($locked, 'status_changed', ['status' => 'failed']);

                return $this->publicPayment($locked);
            }

            $tx = (string) ($remote['transaction_id'] ?? $decoded['transaction_id'] ?? '');
            if ($tx === '') {
                $this->flag($locked, 'missing_transaction');

                return $this->publicPayment($locked);
            }

            $locked->provider_transaction_id = $tx;
            $locked->status = 'paid';
            $locked->paid_at = now();
            $locked->save();
            $this->log($locked, 'status_changed', ['status' => 'paid']);

            return $this->publicPayment($locked);
        });
    }

    public function publicStatus(string $publicId): array
    {
        $this->settings->assertPaymentsEnabled();
        $payment = GiftPayment::where('public_id', $publicId)->first();
        if (!$payment) {
            throw new GiftHttpException('Not found', 404);
        }

        return $this->publicPayment($payment);
    }

    public function listForHost(int $eventId, int $userId): array
    {
        $this->settings->assertPaymentsEnabled();
        $this->events->assertEventAccess($eventId, $userId);

        return GiftPayment::where('event_id', $eventId)
            ->orderByDesc('id')
            ->get()
            ->map(fn (GiftPayment $p) => $this->hostPayment($p))
            ->all();
    }

    public function markThanks(int $eventId, int $userId, string $publicId, bool $thanks): array
    {
        $this->settings->assertPaymentsEnabled();
        $this->events->assertEventAccess($eventId, $userId);
        $payment = GiftPayment::where('event_id', $eventId)->where('public_id', $publicId)->first();
        if (!$payment) {
            throw new GiftHttpException('Not found', 404);
        }
        $payment->thanks_sent = $thanks;
        $payment->save();

        return $this->hostPayment($payment);
    }

    public function mockComplete(string $pageId, string $outcome): array
    {
        $this->settings->assertPaymentsEnabled();
        if (!config('gifts.mock.page_enabled') || !in_array(config('app.env'), ['local', 'testing', 'development'], true)) {
            throw new GiftHttpException('Not found', 404);
        }
        $driver = GiftPaymentDriverFactory::make();
        if (!$driver instanceof MockGiftPaymentDriver) {
            throw new GiftHttpException('Not found', 404);
        }
        $result = $driver->completeMockPage($pageId, $outcome);
        if (!$result) {
            throw new GiftHttpException('Not found', 404);
        }
        try {
            $this->handleCallback($result['raw'], $result['signature']);
        } catch (GiftHttpException $ex) {
            if ($ex->status() !== 401) {
                throw $ex;
            }
        }

        return $this->publicStatus($result['payment_id']);
    }

    public function mockPage(string $pageId): array
    {
        $this->settings->assertPaymentsEnabled();
        if (!config('gifts.mock.page_enabled') || !in_array(config('app.env'), ['local', 'testing', 'development'], true)) {
            throw new GiftHttpException('Not found', 404);
        }
        $driver = GiftPaymentDriverFactory::make();
        $state = $driver instanceof MockGiftPaymentDriver ? $driver->pageState($pageId) : null;
        if (!$state) {
            throw new GiftHttpException('Not found', 404);
        }
        $payment = GiftPayment::where('public_id', $state['payment_id'])->first();
        if (!$payment) {
            throw new GiftHttpException('Not found', 404);
        }

        return [
            'page_id' => $pageId,
            'payment' => $this->publicPayment($payment),
            'event_name' => Event::find($payment->event_id)?->name,
        ];
    }

    private function assertAmount(int $amount, EventGiftSetting $settings): void
    {
        $cap = (int) config('gifts.absolute_cap_agorot');
        $max = min((int) $settings->max_amount, $cap);
        if ($amount < (int) $settings->min_amount || $amount > $max || $amount > $cap) {
            throw new GiftHttpException('הסכום מחוץ לטווח המותר.', 422);
        }
    }

    private function feeAmount(int $giftAmount, EventGiftSetting $settings): int
    {
        return (int) round($giftAmount * ((float) $settings->fee_percent) / 100);
    }

    private function hitCreateLimits(string $ip, int $eventId): void
    {
        $ipKey = 'gift-create-ip:' . $ip;
        $eventKey = 'gift-create-event:' . $eventId;
        $ipMax = (int) config('gifts.rate_limit.per_ip_per_minute', 10);
        $eventMax = (int) config('gifts.rate_limit.per_event_per_minute', 30);
        if (RateLimiter::tooManyAttempts($ipKey, $ipMax) || RateLimiter::tooManyAttempts($eventKey, $eventMax)) {
            throw new GiftHttpException('יותר מדי ניסיונות. נסו שוב בעוד רגע.', 429);
        }
        RateLimiter::hit($ipKey, 60);
        RateLimiter::hit($eventKey, 60);
    }

    private function mismatchReason(GiftPayment $payment, array $callback, array $remote): ?string
    {
        if ((string) ($callback['payment_id'] ?? '') !== (string) $payment->public_id) {
            return 'payment_id_mismatch';
        }
        if ((string) ($callback['page_id'] ?? '') !== (string) $payment->provider_page_id) {
            return 'page_id_mismatch';
        }
        if ((string) ($remote['page_id'] ?? '') !== (string) $payment->provider_page_id) {
            return 'provider_page_mismatch';
        }
        if ((string) ($remote['payment_id'] ?? '') !== (string) $payment->public_id) {
            return 'provider_payment_mismatch';
        }
        if ((int) ($callback['amount'] ?? -1) !== (int) $payment->total_amount) {
            return 'amount_mismatch';
        }
        if ((int) ($remote['amount'] ?? -1) !== (int) $payment->total_amount) {
            return 'provider_amount_mismatch';
        }
        if (strtoupper((string) ($callback['currency'] ?? '')) !== strtoupper((string) $payment->currency)) {
            return 'currency_mismatch';
        }
        if (strtoupper((string) ($remote['currency'] ?? '')) !== strtoupper((string) $payment->currency)) {
            return 'provider_currency_mismatch';
        }
        $cbTx = (string) ($callback['transaction_id'] ?? '');
        $remoteTx = (string) ($remote['transaction_id'] ?? '');
        if ($cbTx === '' || $remoteTx === '' || $cbTx !== $remoteTx) {
            return 'transaction_mismatch';
        }

        return null;
    }

    private function flag(GiftPayment $payment, string $reason): void
    {
        $payment->flagged = true;
        $payment->flag_reason = $reason;
        $payment->save();
        Log::warning('gift_payment_flagged', [
            'payment_id' => $payment->public_id,
            'reason' => $reason,
        ]);
    }

    private function log(GiftPayment $payment, string $type, array $payload): void
    {
        GiftPaymentEvent::create([
            'gift_payment_id' => $payment->id,
            'type' => $type,
            'payload' => $this->sanitize($payload),
            'created_at' => now(),
        ]);
    }

    private function sanitize(array $payload): array
    {
        $blocked = ['card', 'card_number', 'cvv', 'cvc', 'pan', 'secret', 'token', 'password', 'authorization'];
        $clean = [];
        foreach ($payload as $key => $value) {
            $lk = strtolower((string) $key);
            foreach ($blocked as $bad) {
                if (str_contains($lk, $bad)) {
                    continue 2;
                }
            }
            $clean[$key] = is_array($value) ? $this->sanitize($value) : $value;
        }

        return $clean;
    }

    private function publicPayment(GiftPayment $payment): array
    {
        return [
            'public_id' => $payment->public_id,
            'status' => $payment->status,
            'gift_amount' => $payment->gift_amount,
            'fee_amount' => $payment->fee_amount,
            'total_amount' => $payment->total_amount,
            'currency' => $payment->currency,
            'payer_name' => $payment->payer_name,
            'blessing' => $payment->blessing,
        ];
    }

    private function hostPayment(GiftPayment $payment): array
    {
        return $this->publicPayment($payment) + [
            'payer_contact' => $payment->payer_contact,
            'thanks_sent' => (bool) $payment->thanks_sent,
            'flagged' => (bool) $payment->flagged,
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'created_at' => $payment->created_at?->toIso8601String(),
        ];
    }

    private function clip(mixed $value, int $max): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
