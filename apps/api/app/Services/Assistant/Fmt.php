<?php

namespace App\Services\Assistant;

use Carbon\Carbon;

/** Hebrew-friendly number / money / date formatting for assistant texts. */
final class Fmt
{
    public static function n(int|float $n): string
    {
        return number_format((float) $n, 0, '.', ',');
    }

    public static function ils(int|float $n): string
    {
        return self::n($n) . ' ₪';
    }

    public static function date(?string $date): string
    {
        return $date ? Carbon::parse($date)->format('j.n.Y') : '';
    }

    public static function vendorCategory(string $key): string
    {
        foreach ((array) config('vendors.categories', []) as $c) {
            if (($c['key'] ?? null) === $key) {
                return (string) $c['name_he'];
            }
        }

        return $key;
    }

    /** Short singular for prompts ("מצאו לי צלם"). */
    public static function vendorNoun(string $key): string
    {
        return [
            'venue' => 'אולם', 'catering' => 'קייטרינג', 'photo' => 'צלם', 'video' => 'צלם וידאו', 'dj' => 'דיג׳יי',
            'band' => 'להקה', 'flowers' => 'מעצב פרחים', 'makeup' => 'מאפרת', 'attractions' => 'אטרקציה', 'cake' => 'עוגה',
            'sound' => 'הגברה', 'print' => 'הזמנות',
        ][$key] ?? $key;
    }
}
