<?php

namespace App\Services\Gifts;

use App\Models\Event;
use App\Models\EventGiftRecipient;
use App\Models\GiftPayment;

interface GiftPaymentDriver
{
    public function name(): string;

    /**
     * @return array{page_id: string, redirect_url: string}
     */
    public function createPaymentPage(GiftPayment $payment): array;

    public function verifyCallback(string $rawBody, ?string $signature): bool;

    /**
     * @return array{status: string, amount: int, currency: string, transaction_id: ?string, page_id: ?string, payment_id: ?string}
     */
    public function fetchTransaction(GiftPayment $payment, array $callback): array;

    public function refund(GiftPayment $payment): array;

    public function createRecipient(Event $event): EventGiftRecipient;

    public function kycStatus(EventGiftRecipient $recipient): string;
}
