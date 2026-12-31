<?php

namespace App\Services\Gifts;

use App\Models\EventConfig;

/**
 * Couple gift-link settings (stage 1). gift_link stays the source of truth for the URL.
 * Gifts are treated as off unless the toggle is on AND a valid https link is stored.
 */
class GiftLink
{
    public const MODE_EXTERNAL_LINK = 'external_link';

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

    public static function mode(?EventConfig $config): string
    {
        $mode = trim((string) ($config?->gift_mode ?? ''));

        return $mode !== '' ? $mode : self::MODE_EXTERNAL_LINK;
    }

    public static function enabled(?EventConfig $config): bool
    {
        return (bool) ($config?->gift_enabled);
    }

    /** Toggle on, external-link mode, and a valid stored URL. */
    public static function isActive(?EventConfig $config): bool
    {
        return self::enabled($config)
            && self::mode($config) === self::MODE_EXTERNAL_LINK
            && self::isValid($config?->gift_link);
    }

    public static function publicUrl(?EventConfig $config): string
    {
        return self::isActive($config) ? self::normalize($config?->gift_link) : '';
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
