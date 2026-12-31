<?php

namespace App\Services\Gifts;

use App\Models\EventConfig;
use App\Models\EventGiftSetting;

/**
 * Couple gift settings. Stage 2 stores the toggle/mode on event_gift_settings.
 * gift_link / external_link stay in sync so existing events keep working.
 */
class GiftLink
{
    public const MODE_EXTERNAL_LINK = 'external_link';

    public const MODE_OFF = 'off';

    public const MODE_PAYMENTS = 'payments';

    public const MAX_LENGTH = 500;

    public static function normalize(?string $link): string
    {
        return trim((string) $link);
    }

    public static function isValid(?string $link): bool
    {
        $link = self::normalize($link);
        if ($link === '' || strlen($link) > self::MAX_LENGTH) {
            return false;
        }
        if (!preg_match('#^https://#i', $link)) {
            return false;
        }
        if (filter_var($link, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($link);

        return is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && trim((string) ($parts['host'] ?? '')) !== '';
    }

    public static function settingsFor(?EventConfig $config): ?EventGiftSetting
    {
        if (!$config?->event_id) {
            return null;
        }

        return EventGiftSetting::where('event_id', $config->event_id)->first();
    }

    public static function mode(?EventConfig $config): string
    {
        $settings = self::settingsFor($config);
        if ($settings) {
            return $settings->mode ?: self::MODE_OFF;
        }
        if (!self::enabled($config)) {
            return self::MODE_OFF;
        }
        $mode = trim((string) ($config?->gift_mode ?? ''));

        return $mode !== '' ? $mode : self::MODE_EXTERNAL_LINK;
    }

    public static function enabled(?EventConfig $config): bool
    {
        $settings = self::settingsFor($config);
        if ($settings) {
            return $settings->mode !== self::MODE_OFF;
        }

        return (bool) ($config?->gift_enabled);
    }

    public static function storedLink(?EventConfig $config): string
    {
        $settings = self::settingsFor($config);
        if ($settings && self::normalize($settings->external_link) !== '') {
            return self::normalize($settings->external_link);
        }

        return self::normalize($config?->gift_link);
    }

    public static function isActive(?EventConfig $config): bool
    {
        $mode = self::mode($config);
        if ($mode === self::MODE_OFF) {
            return false;
        }
        if ($mode === self::MODE_PAYMENTS) {
            return (bool) config('gifts.payments_enabled');
        }

        return self::isValid(self::storedLink($config));
    }

    public static function publicUrl(?EventConfig $config): string
    {
        if (!self::isActive($config)) {
            return '';
        }
        if (self::mode($config) === self::MODE_PAYMENTS) {
            return '';
        }

        return self::storedLink($config);
    }

    public static function warning(?EventConfig $config): ?string
    {
        if (!self::enabled($config)) {
            return null;
        }
        if (self::isActive($config)) {
            return null;
        }

        return 'המתנות מופעלות, אבל אין קישור תקין. עד שיוגדר קישור https האורחים לא יראו את המתנה.';
    }
}
