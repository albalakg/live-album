<?php

namespace App\Services\Vendors;

/** Reference lookups over config/vendors.php (regions, cities, styles, event types). */
class VendorReference
{
    public static function regions(): array
    {
        return (array) config('vendors.regions', []);
    }

    public static function regionName(?string $key): ?string
    {
        return $key ? (self::regions()[$key]['name'] ?? null) : null;
    }

    public static function regionOfCity(?string $city): ?string
    {
        $city = self::normCity($city);
        if ($city === '') {
            return null;
        }
        foreach (self::regions() as $key => $r) {
            foreach ((array) $r['cities'] as $c) {
                if (self::normCity($c) === $city) {
                    return $key;
                }
            }
        }

        return null;
    }

    /** First known city named inside a free-text address ("רחוב הרצל 5, רמת גן" -> "רמת גן"). Longest match wins. */
    public static function cityInText(?string $text): ?string
    {
        $text = (string) $text;
        if ($text === '') {
            return null;
        }
        $best = null;
        foreach (self::regions() as $r) {
            foreach ((array) $r['cities'] as $c) {
                if (mb_strpos($text, $c) !== false && ($best === null || mb_strlen($c) > mb_strlen($best))) {
                    $best = $c;
                }
            }
        }

        return $best;
    }

    public static function normCity(?string $city): string
    {
        $city = trim((string) $city);
        $city = str_replace(['־', '-'], ' ', $city);

        return preg_replace('/\s+/u', ' ', $city) ?? $city;
    }

    public static function styles(): array
    {
        return (array) config('vendors.styles', []);
    }

    public static function eventTypes(): array
    {
        return (array) config('vendors.event_types', []);
    }

    public static function normalizeEventType(?string $type): string
    {
        $type = strtolower(trim((string) $type));
        $aliases = (array) config('vendors.event_type_aliases', []);
        $type = $aliases[$type] ?? $type;

        return array_key_exists($type, self::eventTypes()) ? $type : 'other';
    }

    public static function eventTypeName(string $type): string
    {
        return self::eventTypes()[$type] ?? 'אירוע';
    }

    /** @return array<string,float> category key => share of the event budget */
    public static function shares(string $eventType, ?array $override = null): array
    {
        $all = (array) config('vendors.budget_shares', []);
        $base = $all[$eventType] ?? $all['wedding'] ?? [];
        foreach ((array) $override as $k => $v) {
            if (is_numeric($v) && $v >= 0 && $v <= 1) {
                $base[(string) $k] = (float) $v;
            }
        }

        return $base;
    }
}
