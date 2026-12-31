<?php

namespace App\Services\Gifts;

use App\Exceptions\GiftHttpException;
use App\Models\Event;
use App\Models\EventConfig;
use App\Models\EventGiftRecipient;
use App\Models\EventGiftSetting;
use App\Services\Events\EventService;
use App\Services\Users\UserService;

class GiftSettingsService
{
    public function __construct(private ?EventService $events = null)
    {
        $this->events ??= new EventService(new UserService());
    }

    public function forEvent(int $eventId): EventGiftSetting
    {
        $defaults = config('gifts.defaults');
        $config = EventConfig::where('event_id', $eventId)->first();
        $link = GiftLink::normalize($config?->gift_link);
        $mode = 'off';
        if ($config && GiftLink::enabled($config) && GiftLink::isValid($link)) {
            $mode = 'external_link';
        } elseif ($config && GiftLink::enabled($config)) {
            $mode = 'external_link';
        }

        return EventGiftSetting::firstOrCreate(
            ['event_id' => $eventId],
            [
                'mode' => $mode,
                'suggested_amounts' => $defaults['suggested_amounts'],
                'min_amount' => $defaults['min_amount'],
                'max_amount' => $defaults['max_amount'],
                'fee_percent' => $defaults['fee_percent'],
                'fee_payer' => $defaults['fee_payer'],
                'external_link' => $link !== '' ? $link : null,
            ]
        );
    }

    public function hostPayload(int $eventId, int $userId): array
    {
        $this->events->assertEventAccess($eventId, $userId);
        $settings = $this->forEvent($eventId);
        $recipient = EventGiftRecipient::where('event_id', $eventId)->where('provider', 'mock')->first();
        $config = EventConfig::where('event_id', $eventId)->first();

        return [
            'payments_enabled' => (bool) config('gifts.payments_enabled'),
            'mode' => $settings->mode,
            'gift_enabled' => $settings->mode !== 'off',
            'external_link' => $settings->external_link ?: ($config?->gift_link),
            'suggested_amounts' => $settings->suggested_amounts ?: config('gifts.defaults.suggested_amounts'),
            'min_amount' => $settings->min_amount,
            'max_amount' => $settings->max_amount,
            'fee_percent' => $settings->fee_percent,
            'fee_payer' => $settings->fee_payer,
            'absolute_cap' => (int) config('gifts.absolute_cap_agorot'),
            'currency' => config('gifts.currency'),
            'recipient' => $recipient ? [
                'provider' => $recipient->provider,
                'kyc_status' => $recipient->kyc_status,
                'provider_recipient_id' => $recipient->provider_recipient_id,
            ] : [
                'provider' => 'mock',
                'kyc_status' => 'not_started',
                'provider_recipient_id' => null,
            ],
            'warning' => $this->warning($settings),
        ];
    }

    public function update(int $eventId, int $userId, array $data): array
    {
        $this->events->assertEventAccess($eventId, $userId);
        $settings = $this->forEvent($eventId);
        $paymentsOn = (bool) config('gifts.payments_enabled');

        if (array_key_exists('mode', $data)) {
            $mode = (string) $data['mode'];
            $allowed = $paymentsOn ? ['off', 'external_link', 'payments'] : ['off', 'external_link'];
            if (!in_array($mode, $allowed, true)) {
                throw new GiftHttpException('מצב המתנות אינו זמין.', 422);
            }
            $settings->mode = $mode;
        }
        if (array_key_exists('external_link', $data)) {
            $link = GiftLink::normalize($data['external_link'] ?? '');
            if ($link !== '' && !GiftLink::isValid($link)) {
                throw new GiftHttpException('קישור המתנה חייב להיות כתובת https תקינה באורך סביר.', 422);
            }
            $settings->external_link = $link !== '' ? $link : null;
        }
        if (array_key_exists('suggested_amounts', $data)) {
            $amounts = array_values(array_filter(array_map('intval', (array) $data['suggested_amounts']), fn ($n) => $n > 0));
            $settings->suggested_amounts = array_slice($amounts, 0, 8);
        }
        if (array_key_exists('min_amount', $data)) {
            $settings->min_amount = max(100, (int) $data['min_amount']);
        }
        if (array_key_exists('max_amount', $data)) {
            $settings->max_amount = (int) $data['max_amount'];
        }
        if ($settings->max_amount < $settings->min_amount) {
            throw new GiftHttpException('סכום מקסימום חייב להיות לפחות כמו המינימום.', 422);
        }
        $cap = (int) config('gifts.absolute_cap_agorot');
        if ($settings->max_amount > $cap) {
            throw new GiftHttpException('סכום מקסימום גבוה מהתקרה המותרת.', 422);
        }
        if (array_key_exists('fee_payer', $data) && in_array($data['fee_payer'], ['guest', 'couple'], true)) {
            $settings->fee_payer = $data['fee_payer'];
        }
        if (array_key_exists('fee_percent', $data)) {
            $settings->fee_percent = max(0, min(20, (float) $data['fee_percent']));
        }
        $settings->save();
        $this->syncEventConfig($eventId, $settings);

        return $this->hostPayload($eventId, $userId);
    }

    public function startOnboarding(int $eventId, int $userId): array
    {
        $this->assertPaymentsEnabled();
        $event = $this->events->assertEventAccess($eventId, $userId);
        GiftPaymentDriverFactory::make()->createRecipient($event);

        return $this->hostPayload($eventId, $userId);
    }

    public function refreshKyc(int $eventId, int $userId): array
    {
        $this->assertPaymentsEnabled();
        $this->events->assertEventAccess($eventId, $userId);
        $recipient = EventGiftRecipient::where('event_id', $eventId)->where('provider', 'mock')->first();
        if ($recipient && $recipient->kyc_status === 'pending') {
            $recipient->kyc_status = 'verified';
            $recipient->save();
        }

        return $this->hostPayload($eventId, $userId);
    }

    public function publicSettingsBySlug(string $slug): array
    {
        $this->assertPaymentsEnabled();
        $hub = \App\Models\EventHub::where('slug', strtolower(trim($slug)))->first();
        if (!$hub || !$hub->is_published) {
            throw new GiftHttpException('Not found', 404);
        }
        $settings = $this->forEvent((int) $hub->event_id);
        if ($settings->mode !== 'payments') {
            throw new GiftHttpException('Not found', 404);
        }
        $event = Event::find($hub->event_id);

        return [
            'event_name' => $event?->name,
            'slug' => $hub->slug,
            'suggested_amounts' => $settings->suggested_amounts ?: config('gifts.defaults.suggested_amounts'),
            'min_amount' => $settings->min_amount,
            'max_amount' => min($settings->max_amount, (int) config('gifts.absolute_cap_agorot')),
            'fee_percent' => $settings->fee_percent,
            'fee_payer' => $settings->fee_payer,
            'currency' => config('gifts.currency'),
        ];
    }

    public function assertPaymentsEnabled(): void
    {
        if (!config('gifts.payments_enabled')) {
            throw new GiftHttpException('Not found', 404);
        }
    }

    public function syncEventConfig(int $eventId, EventGiftSetting $settings): void
    {
        $config = EventConfig::firstOrCreate(['event_id' => $eventId]);
        $config->gift_link = $settings->external_link;
        $config->gift_enabled = $settings->mode !== 'off';
        $config->gift_mode = $settings->mode === 'payments' ? 'external_link' : ($settings->mode === 'off' ? 'external_link' : $settings->mode);
        $config->save();
        (new \App\Services\EventHub\EventHubCacheService())->forgetForEvent($eventId);
    }

    private function warning(EventGiftSetting $settings): ?string
    {
        if ($settings->mode === 'off') {
            return null;
        }
        if ($settings->mode === 'external_link' && !GiftLink::isValid($settings->external_link)) {
            return 'המתנות מופעלות, אבל אין קישור תקין. עד שיוגדר קישור https האורחים לא יראו את המתנה.';
        }

        return null;
    }
}
