<?php

namespace App\Services\Gifts;

use App\Models\Event;
use App\Models\EventGiftRecipient;
use App\Models\GiftPayment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Local mock of a licensed split-payment provider. Gift money never touches SnapShare.
 * Tests can set config('gifts.mock.outcome') to success|failure|amount_mismatch|bad_signature.
 */
class MockGiftPaymentDriver implements GiftPaymentDriver
{
    public function name(): string
    {
        return 'mock';
    }

    public function createPaymentPage(GiftPayment $payment): array
    {
        $pageId = 'mockpage_' . Str::lower(Str::random(16));
        $client = rtrim((string) config('app.client_url'), '/');

        Cache::put($this->pageKey($pageId), [
            'payment_id' => $payment->public_id,
            'amount' => $payment->total_amount,
            'currency' => $payment->currency,
            'status' => 'pending',
            'transaction_id' => null,
        ], now()->addDay());

        return [
            'page_id' => $pageId,
            'redirect_url' => $client . '/gifts/mock-checkout?page=' . urlencode($pageId),
        ];
    }

    public function verifyCallback(string $rawBody, ?string $signature): bool
    {
        if ($this->outcome() === 'bad_signature') {
            return false;
        }
        $secret = (string) config('gifts.mock.secret');
        if ($secret === '' || $signature === null || $signature === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    public function fetchTransaction(GiftPayment $payment, array $callback): array
    {
        $pageId = (string) ($callback['page_id'] ?? $payment->provider_page_id ?? '');
        $stored = Cache::get($this->pageKey($pageId), []);
        $outcome = $this->outcome();
        $amount = (int) ($stored['amount'] ?? $payment->total_amount);
        if ($outcome === 'amount_mismatch') {
            $amount = $amount + 100;
        }
        $status = $outcome === 'failure' ? 'failed' : (string) ($stored['status'] ?? 'paid');
        if ($outcome === 'success' || $outcome === 'amount_mismatch' || $outcome === 'bad_signature') {
            $status = $status === 'failed' ? 'failed' : 'paid';
        }

        return [
            'status' => $status,
            'amount' => $amount,
            'currency' => (string) ($stored['currency'] ?? $payment->currency),
            'transaction_id' => $stored['transaction_id'] ?? ($callback['transaction_id'] ?? null),
            'page_id' => $pageId !== '' ? $pageId : null,
            'payment_id' => $stored['payment_id'] ?? ($callback['payment_id'] ?? null),
        ];
    }

    public function refund(GiftPayment $payment): array
    {
        return ['status' => 'refunded', 'transaction_id' => $payment->provider_transaction_id];
    }

    public function createRecipient(Event $event): EventGiftRecipient
    {
        return EventGiftRecipient::updateOrCreate(
            ['event_id' => $event->id, 'provider' => $this->name()],
            [
                'provider_recipient_id' => 'mockrcp_' . $event->id,
                'kyc_status' => 'pending',
            ]
        );
    }

    public function kycStatus(EventGiftRecipient $recipient): string
    {
        return $recipient->kyc_status ?: 'not_started';
    }

    public function completeMockPage(string $pageId, string $outcome = 'success'): array
    {
        $stored = Cache::get($this->pageKey($pageId));
        if (!is_array($stored)) {
            return [];
        }
        $tx = 'mocktx_' . Str::lower(Str::random(16));
        $stored['status'] = $outcome === 'success' ? 'paid' : 'failed';
        $stored['transaction_id'] = $tx;
        Cache::put($this->pageKey($pageId), $stored, now()->addDay());

        $payload = [
            'payment_id' => $stored['payment_id'],
            'page_id' => $pageId,
            'transaction_id' => $tx,
            'amount' => $stored['amount'],
            'currency' => $stored['currency'],
            'status' => $stored['status'],
        ];
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha256', $raw, (string) config('gifts.mock.secret'));
        if ($this->outcome() === 'bad_signature' || $outcome === 'bad_signature') {
            $signature = 'invalid';
        }
        if ($this->outcome() === 'amount_mismatch' || $outcome === 'amount_mismatch') {
            $payload['amount'] = ((int) $payload['amount']) + 100;
            $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);
            $signature = hash_hmac('sha256', $raw, (string) config('gifts.mock.secret'));
        }

        return ['raw' => $raw, 'signature' => $signature, 'payload' => $payload, 'payment_id' => $stored['payment_id']];
    }

    public function pageState(string $pageId): ?array
    {
        $stored = Cache::get($this->pageKey($pageId));

        return is_array($stored) ? $stored : null;
    }

    private function outcome(): string
    {
        return (string) config('gifts.mock.outcome', 'success');
    }

    private function pageKey(string $pageId): string
    {
        return 'gift-mock-page:' . $pageId;
    }
}
