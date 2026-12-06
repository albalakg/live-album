<?php

namespace App\Services\Vendors;

use App\Models\Event;
use App\Models\Vendor;
use App\Services\Ai\Ai;
use App\Services\Ai\Data\AiMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Grok is used for two small things only, both on the fast tier through Ai::feature() (logged to ai_usage_logs):
 *  1. vendor_search: free text ("צלם רומנטי בשרון עד 7,000") -> filters. Code runs the query.
 *  2. vendor_recommendations: 2-3 sentence "why it fits" from facts the code already computed.
 * Neither call receives the host's contact details or guest data. Both fall back to code when AI fails or is off.
 */
class VendorAiService
{
    public const FEATURE_SEARCH = 'vendor_search';
    public const FEATURE_EXPLAIN = 'vendor_recommendations';

    // ───────────────────────── free-text search ─────────────────────────

    public function parse(Event $event, int $userId, string $text): array
    {
        $text = trim(mb_substr($text, 0, 300));
        $rules = $this->rules($text);
        if ($text === '' || !Ai::isAvailable()) {
            return ['filters' => $rules, 'source' => 'rules', 'summary' => $this->summary($rules)];
        }

        try {
            $cats = $this->categoryKeys();
            $result = Ai::feature(self::FEATURE_SEARCH)
                ->forUser($userId)
                ->forEvent($event->id)
                ->json(self::searchSchema($cats), [
                    AiMessage::system(
                        'אתה ממיר בקשת חיפוש ספקים לאירוע בישראל לפילטרים. החזר רק JSON לפי הסכמה. '
                        . 'category אחד מ: ' . implode(', ', $cats) . '. region אחד מ: ' . implode(', ', array_keys(VendorReference::regions()))
                        . ' (north=צפון, sharon=השרון, dan=גוש דן/תל אביב, shfela=שפלה ומרכז, jlm=ירושלים, south=דרום). '
                        . 'style אחד מ: ' . implode(', ', array_keys(VendorReference::styles())) . '. '
                        . 'max_price בשקלים שלמים. ערך שלא נאמר במפורש = null. אל תמציא ספקים.'
                    ),
                    AiMessage::user($text),
                ]);
            $filters = $this->cleanFilters((array) $result->data);

            return ['filters' => $filters, 'source' => 'ai', 'summary' => $this->summary($filters)];
        } catch (Throwable $e) {
            Log::info('vendor_search fallback to rules', ['error' => class_basename($e)]);

            return ['filters' => $rules, 'source' => 'rules', 'summary' => $this->summary($rules)];
        }
    }

    public static function searchSchema(array $cats): array
    {
        $nullable = fn (array $enum) => ['type' => ['string', 'null'], 'enum' => array_merge($enum, [null])];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['category', 'region', 'city', 'max_price', 'style', 'guests', 'min_rating'],
            'properties' => [
                'category' => $nullable($cats),
                'region' => $nullable(array_keys(VendorReference::regions())),
                'city' => ['type' => ['string', 'null']],
                'max_price' => ['type' => ['integer', 'null']],
                'style' => $nullable(array_keys(VendorReference::styles())),
                'guests' => ['type' => ['integer', 'null']],
                'min_rating' => ['type' => ['number', 'null']],
            ],
        ];
    }

    /** Keep only values the catalog understands. */
    public function cleanFilters(array $d): array
    {
        $cats = $this->categoryKeys();
        $out = [
            'category' => in_array($d['category'] ?? null, $cats, true) ? $d['category'] : null,
            'region' => array_key_exists((string) ($d['region'] ?? ''), VendorReference::regions()) ? $d['region'] : null,
            'city' => null,
            'max_price' => isset($d['max_price']) && is_numeric($d['max_price']) && $d['max_price'] > 0 ? (int) $d['max_price'] : null,
            'style' => array_key_exists((string) ($d['style'] ?? ''), VendorReference::styles()) ? $d['style'] : null,
            'guests' => isset($d['guests']) && is_numeric($d['guests']) && $d['guests'] > 0 ? min(5000, (int) $d['guests']) : null,
            'min_rating' => isset($d['min_rating']) && is_numeric($d['min_rating']) ? max(0, min(5, round((float) $d['min_rating'], 1))) ?: null : null,
        ];
        $city = trim((string) ($d['city'] ?? ''));
        if ($city !== '' && ($r = VendorReference::regionOfCity($city))) {
            $out['city'] = $city;
            $out['region'] ??= $r;
        }

        return $out;
    }

    /** Hebrew keyword parser: the fallback, and what local dev uses without a key. */
    public function rules(string $t): array
    {
        $words = [
            'venue' => ['אולם', 'גן אירועים', 'גני אירועים', 'מקום לאירוע', 'וילה'],
            'catering' => ['קייטרינג', 'שף', 'אוכל'],
            'photo' => ['צלם', 'צלמת', 'צילום', 'סטילס'],
            'video' => ['וידאו', 'צלם וידאו', 'סרט'],
            'dj' => ['דיג׳יי', 'דיג\'יי', 'די ג׳יי', 'dj', 'תקליטן'],
            'band' => ['להקה', 'זמר', 'נגנים', 'מוזיקה חיה'],
            'flowers' => ['פרחים', 'עיצוב', 'חופה'],
            'makeup' => ['איפור', 'מאפרת', 'שיער'],
            'attractions' => ['אטרקציה', 'אטרקציות', 'מתקנים', 'עמדת', '360'],
            'cake' => ['עוגה', 'עוגות', 'קינוח'],
            'sound' => ['הגברה', 'תאורה'],
            'print' => ['הזמנות', 'דפוס', 'הדפסה'],
        ];
        $lower = mb_strtolower($t);
        $category = null;
        foreach (['video', 'dj', 'venue', 'catering', 'photo', 'band', 'makeup', 'attractions', 'cake', 'sound', 'print', 'flowers'] as $k) {
            foreach ($words[$k] as $w) {
                if (mb_strpos($lower, mb_strtolower($w)) !== false) {
                    $category = $k;
                    break 2;
                }
            }
        }
        $category = in_array($category, $this->categoryKeys(), true) ? $category : null;

        $regionWords = [
            'north' => ['צפון', 'גליל', 'חיפה'], 'sharon' => ['שרון', 'השרון'], 'dan' => ['גוש דן', 'מרכז העיר', 'תל אביב'],
            'shfela' => ['שפלה', 'השפלה', 'מרכז'], 'jlm' => ['ירושלים'], 'south' => ['דרום', 'הדרום', 'באר שבע', 'נגב'],
        ];
        $region = null;
        $city = VendorReference::cityInText($t);
        if ($city) {
            $region = VendorReference::regionOfCity($city);
        } else {
            foreach ($regionWords as $k => $ws) {
                foreach ($ws as $w) {
                    if (mb_strpos($t, $w) !== false) {
                        $region = $k;
                        break 2;
                    }
                }
            }
        }

        $styleWords = [
            'romantic' => ['רומנטי'], 'rustic' => ['כפרי'], 'modern' => ['מודרני', 'עכשווי'], 'classic' => ['קלאסי'],
            'fun' => ['שמח', 'אנרגטי', 'מקפיץ'], 'boho' => ['בוהו'],
        ];
        $style = null;
        foreach ($styleWords as $k => $ws) {
            foreach ($ws as $w) {
                if (mb_strpos($t, $w) !== false) {
                    $style = $k;
                    break 2;
                }
            }
        }

        $num = fn (string $s) => (int) str_replace([',', '.'], '', $s);
        $maxPrice = null;
        if (preg_match('/עד\s*₪?\s*([\d][\d,\.]*)\s*(אלף|k)?/u', $t, $m)) {
            $maxPrice = $num($m[1]) * (!empty($m[2]) ? 1000 : 1);
        }
        $guests = null;
        if (preg_match('/([\d][\d,]*)\s*(אורחים|איש|מוזמנים|סועדים)/u', $t, $m)) {
            $guests = $num($m[1]);
        }
        $minRating = null;
        if (preg_match('/(?:דירוג|כוכבים)[^\d]{0,12}(\d(?:\.\d)?)/u', $t, $m)) {
            $minRating = (float) $m[1];
        }

        return $this->cleanFilters([
            'category' => $category, 'region' => $region, 'city' => $city, 'max_price' => $maxPrice,
            'style' => $style, 'guests' => $guests, 'min_rating' => $minRating,
        ]);
    }

    /** Short Hebrew chips that show the host how the text was understood. @return string[] */
    public function summary(array $f): array
    {
        $out = [];
        $cats = \App\Models\VendorCategory::whereIn('key', array_filter([$f['category'] ?? null]))->pluck('name_he', 'key');
        if (!empty($f['category'])) {
            $out[] = $cats[$f['category']] ?? $f['category'];
        }
        if (!empty($f['city'])) {
            $out[] = $f['city'];
        } elseif (!empty($f['region'])) {
            $out[] = VendorReference::regionName($f['region']);
        }
        if (!empty($f['style'])) {
            $out[] = 'סגנון ' . (VendorReference::styles()[$f['style']] ?? $f['style']);
        }
        if (!empty($f['max_price'])) {
            $out[] = 'עד ₪' . number_format($f['max_price']);
        }
        if (!empty($f['guests'])) {
            $out[] = $f['guests'] . ' אורחים';
        }
        if (!empty($f['min_rating'])) {
            $out[] = 'דירוג ' . $f['min_rating'] . '+';
        }

        return $out;
    }

    private function categoryKeys(): array
    {
        return \App\Models\VendorCategory::where('is_active', true)->pluck('key')->all();
    }

    // ───────────────────────── why it fits ─────────────────────────

    public function explain(Event $event, int $userId, Vendor $vendor, array $ctx, array $score): array
    {
        $fallback = $this->fallbackExplanation($vendor, $score);
        if (!Ai::isAvailable()) {
            return ['text' => $fallback, 'source' => 'rules'];
        }

        $facts = [
            'event' => [
                'type' => $ctx['event_type_name'],
                'month' => $ctx['date'] ? substr($ctx['date'], 0, 7) : null,
                'region' => $ctx['region_name'],
                'guests' => $ctx['guests'],
                'styles' => array_map(fn ($s) => VendorReference::styles()[$s] ?? $s, $ctx['styles']),
            ],
            'vendor' => [
                'name' => $vendor->name,
                'category' => $vendor->category->name_he ?? null,
                'city' => $vendor->city,
                'tagline' => $vendor->tagline,
            ],
            'score' => $score['total'],
            'factors' => array_map(fn ($p) => ['factor' => $p['label'], 'fit' => $p['value'], 'fact' => $p['note']], $score['parts']),
        ];
        $key = 'vendor_explain:' . $event->id . ':' . $vendor->id . ':' . md5(json_encode($facts));

        try {
            $text = Cache::remember($key, now()->addDay(), function () use ($event, $userId, $facts) {
                $result = Ai::feature(self::FEATURE_EXPLAIN)
                    ->forUser($userId)
                    ->forEvent($event->id)
                    ->json([
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['text'],
                        'properties' => ['text' => ['type' => 'string', 'maxLength' => 400]],
                    ], [
                        AiMessage::system(
                            'כתוב בעברית 2-3 משפטים קצרים למארח/ת: למה הספק מתאים לאירוע ומה כדאי לבדוק. '
                            . 'השתמש רק בעובדות שקיבלת, בלי להמציא מחירים, ביקורות או פרטי קשר, ובלי סופרלטיבים. החזר JSON.'
                        ),
                        AiMessage::user(json_encode($facts, JSON_UNESCAPED_UNICODE)),
                    ]);
                $t = trim((string) ($result->data['text'] ?? ''));
                if ($t === '') {
                    throw new \RuntimeException('empty');
                }

                return mb_substr($t, 0, 400);
            });

            return ['text' => $text, 'source' => 'ai'];
        } catch (Throwable $e) {
            Log::info('vendor_recommendations fallback', ['error' => class_basename($e)]);

            return ['text' => $fallback, 'source' => 'rules'];
        }
    }

    public function fallbackExplanation(Vendor $vendor, array $score): string
    {
        $good = array_values(array_filter($score['parts'], fn ($p) => $p['value'] >= 0.85));
        $weak = array_values(array_filter($score['parts'], fn ($p) => $p['value'] < 0.5));
        $s = $vendor->name . ' מתאים לאירוע ב-' . $score['total'] . '%.';
        if ($good) {
            $s .= ' לטובתו: ' . implode('; ', array_map(fn ($p) => $p['note'], array_slice($good, 0, 3))) . '.';
        }
        if ($weak) {
            $s .= ' כדאי לבדוק: ' . implode('; ', array_map(fn ($p) => $p['note'], array_slice($weak, 0, 2))) . '.';
        }

        return $s;
    }
}
