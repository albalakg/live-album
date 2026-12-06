<?php

namespace App\Services\Vendors;

use App\Models\Event;
use App\Models\EventBudget;
use App\Models\EventConfig;
use App\Models\EventGuest;
use App\Models\EventVendor;
use App\Models\EventVendorPrefs;
use App\Models\Vendor;
use App\Models\VendorBlockedDate;
use App\Services\Enums\EventGuestStatusEnum;
use Carbon\Carbon;

/**
 * Transparent, code-based match score (0-100) between a vendor and an event. The AI never scores; it only explains.
 * Weights live in config('vendors.weights'): location 25, budget 25, style 15, type 10, guests 10, rating 10, response 5.
 * A factor that does not apply (guests for a DJ) is left out of the denominator.
 */
class VendorMatchService
{
    /** Everything about the event that matching needs. No guest names, no contact details. */
    public function context(Event $event): array
    {
        $prefs = EventVendorPrefs::where('event_id', $event->id)->first();
        $type = VendorReference::normalizeEventType($event->event_type);

        $city = $prefs?->city;
        $citySource = $city ? 'prefs' : null;
        if (!$city) {
            $config = EventConfig::where('event_id', $event->id)->first(['venue_address', 'venue_name']);
            $city = VendorReference::cityInText(($config->venue_address ?? '') . ' ' . ($config->venue_name ?? ''));
            $citySource = $city ? 'venue' : null;
        }
        $region = $prefs?->region ?: VendorReference::regionOfCity($city);

        $budget = $prefs?->budget;
        $budgetRow = null;
        if (!$budget) {
            $budgetRow = EventBudget::where('event_id', $event->id)->first(['total', 'forecast']);
            $budget = $budgetRow && $budgetRow->total > 0 ? (int) $budgetRow->total : null;
        }

        $guests = $prefs?->guests;
        if (!$guests) {
            $budgetRow ??= EventBudget::where('event_id', $event->id)->first(['total', 'forecast']);
            $fg = (int) (($budgetRow->forecast ?? [])['guests'] ?? 0);
            $guests = $fg > 0 ? $fg : null;
        }
        if (!$guests) {
            $heads = (int) EventGuest::where('event_id', $event->id)
                ->whereNotIn('status', [EventGuestStatusEnum::DECLINED, EventGuestStatusEnum::CANCELLED])
                ->sum('party_size');
            $guests = $heads > 0 ? $heads : null;
        }

        $date = $event->starts_at ? Carbon::parse($event->starts_at)->toDateString() : null;
        $styles = array_values(array_intersect((array) ($prefs?->styles ?? []), array_keys(VendorReference::styles())));

        return [
            'event_id' => $event->id,
            'event_type' => $type,
            'event_type_name' => VendorReference::eventTypeName($type),
            'date' => $date,
            'city' => $city,
            'city_source' => $citySource,
            'region' => $region,
            'region_name' => VendorReference::regionName($region),
            'guests' => $guests,
            'budget' => $budget,
            'styles' => $styles,
            'shares' => VendorReference::shares($type, $prefs?->shares),
            'has_prefs' => (bool) $prefs,
        ];
    }

    /** Estimated cost for this event (per-head price x guests). null when the vendor has no price. */
    public function estimate(Vendor $v, array $ctx, ?int $price = null): ?int
    {
        $price ??= $v->price_from;
        if ($price === null || $price <= 0) {
            return null;
        }
        if ($v->price_unit === Vendor::UNIT_HEAD) {
            return $ctx['guests'] ? (int) round($price * $ctx['guests']) : null;
        }

        return (int) $price;
    }

    public function allocation(string $categoryKey, array $ctx): ?int
    {
        $share = (float) ($ctx['shares'][$categoryKey] ?? 0);
        if (!$ctx['budget'] || $share <= 0) {
            return null;
        }

        return (int) round($ctx['budget'] * $share);
    }

    /**
     * @return array{total:int, eligible:bool, parts:list<array{key:string,label:string,weight:int,value:float,note:string}>,
     *               reasons:list<string>, estimate:?int, allocation:?int}
     */
    public function score(Vendor $v, array $ctx): array
    {
        $w = (array) config('vendors.weights');
        $cat = $v->category;
        $catKey = (string) ($cat->key ?? '');
        $parts = [];
        $nf = fn (int $n) => '₪' . number_format($n);

        // Location
        $regions = $v->servedRegions();
        if (!$ctx['region']) {
            $loc = 0.6;
            $locNote = 'לא הוגדר מיקום לאירוע';
        } elseif ($ctx['city'] && $v->city && VendorReference::normCity($v->city) === VendorReference::normCity($ctx['city'])) {
            $loc = 1.0;
            $locNote = 'באותה עיר: ' . $v->city;
        } elseif ($v->region === $ctx['region']) {
            $loc = 0.85;
            $locNote = 'באותו אזור (' . $ctx['region_name'] . ')';
        } elseif (in_array($ctx['region'], $regions, true)) {
            $loc = 0.65;
            $locNote = 'מגיע לאזור ' . $ctx['region_name'];
        } else {
            $loc = 0.0;
            $locNote = 'לא מגיע לאזור ' . $ctx['region_name'];
        }
        $parts[] = ['key' => 'location', 'label' => 'מיקום', 'weight' => (int) $w['location'], 'value' => $loc, 'note' => $locNote];

        // Budget
        $estimate = $this->estimate($v, $ctx);
        $alloc = $this->allocation($catKey, $ctx);
        if ($v->price_on_request || $estimate === null) {
            $bd = 0.5;
            $bn = $v->price_on_request ? 'מחיר לפי הצעה' : 'אין מספיק נתונים להערכת מחיר';
        } elseif ($alloc === null) {
            $bd = 0.6;
            $bn = 'לא הוגדר תקציב לקטגוריה';
        } elseif ($estimate <= $alloc) {
            $bd = 1.0;
            $bn = 'בתקציב: ' . $nf($estimate) . ' מתוך ' . $nf($alloc) . ' שהוקצו';
        } else {
            $bd = $estimate <= $alloc * 1.2 ? 0.6 : ($estimate <= $alloc * 1.5 ? 0.25 : 0.0);
            $bn = 'מעל ההקצאה: ' . $nf($estimate) . ' מול ' . $nf($alloc);
        }
        $parts[] = ['key' => 'budget', 'label' => 'תקציב', 'weight' => (int) $w['budget'], 'value' => $bd, 'note' => $bn];

        // Style
        $vStyles = $v->tagValues('style');
        $styleNames = VendorReference::styles();
        if (!$ctx['styles']) {
            $st = 0.6;
            $sn = 'לא נבחר סגנון לאירוע';
        } else {
            $hit = array_values(array_intersect($ctx['styles'], $vStyles));
            $st = count($hit) / max(1, count($ctx['styles']));
            $sn = $hit
                ? 'סגנון תואם: ' . implode(', ', array_map(fn ($s) => $styleNames[$s] ?? $s, $hit))
                : 'אין חפיפת סגנון';
        }
        $parts[] = ['key' => 'style', 'label' => 'סגנון', 'weight' => (int) $w['style'], 'value' => $st, 'note' => $sn];

        // Event type
        $types = $v->tagValues('event_type');
        if (!$types) {
            $ty = 0.6;
            $tn = 'לא צוינה התמחות';
        } elseif (in_array($ctx['event_type'], $types, true)) {
            $ty = 1.0;
            $tn = 'מתמחה ב' . $ctx['event_type_name'];
        } else {
            $ty = 0.2;
            $tn = 'לא מתמחה ב' . $ctx['event_type_name'];
        }
        $parts[] = ['key' => 'type', 'label' => 'סוג אירוע', 'weight' => (int) $w['type'], 'value' => $ty, 'note' => $tn];

        // Guests (venues and catering only)
        if (($cat->uses_capacity ?? false) && ($v->capacity_min || $v->capacity_max) && $ctx['guests']) {
            $min = (int) ($v->capacity_min ?? 0);
            $max = (int) ($v->capacity_max ?? PHP_INT_MAX);
            $ok = $ctx['guests'] >= $min && $ctx['guests'] <= $max;
            $range = $min . '–' . ($v->capacity_max ?? '∞');
            $parts[] = ['key' => 'guests', 'label' => 'כמות אורחים', 'weight' => (int) $w['guests'], 'value' => $ok ? 1.0 : 0.2,
                'note' => $ok ? "מתאים ל-{$ctx['guests']} אורחים ({$range})" : "מתאים ל-{$range} אורחים בלבד"];
        }

        // Rating, weighted by the number of reviews
        $n = (int) $v->rating_count;
        if ($n === 0) {
            $rt = 0.3;
            $rn = 'עדיין אין ביקורות';
        } else {
            $conf = min(1, $n / max(1, (int) config('vendors.rating_confidence_reviews', 40)));
            $rt = min(1, max(0, ($v->rating_avg - 4)) * (0.5 + 0.5 * $conf));
            $rn = number_format($v->rating_avg, 1) . ' מתוך ' . $n . ' ביקורות';
        }
        $parts[] = ['key' => 'rating', 'label' => 'דירוג', 'weight' => (int) $w['rating'], 'value' => $rt, 'note' => $rn];

        // Response time
        $h = $v->response_hours;
        if ($h === null) {
            $rs = 0.5;
            $rsn = 'אין עדיין נתון על זמן תגובה';
        } else {
            $rs = $h <= 2 ? 1.0 : ($h <= 5 ? 0.6 : 0.3);
            $rsn = 'משיב בממוצע תוך ' . ($h <= 1 ? 'שעה' : $h . ' שעות');
        }
        $parts[] = ['key' => 'response', 'label' => 'זמן תגובה', 'weight' => (int) $w['response'], 'value' => $rs, 'note' => $rsn];

        $num = 0.0;
        $den = 0;
        foreach ($parts as $p) {
            $num += $p['weight'] * $p['value'];
            $den += $p['weight'];
        }
        $total = $den ? (int) round(($num / $den) * 100) : 0;

        $reasons = [];
        foreach ($parts as $p) {
            if ($p['value'] >= 0.85) {
                $reasons[] = $p['note'];
            }
        }

        return [
            'total' => $total,
            'eligible' => $loc > 0,
            'parts' => array_map(fn ($p) => array_merge($p, ['value' => round($p['value'], 2)]), $parts),
            'reasons' => array_slice($reasons, 0, 3),
            'estimate' => $estimate,
            'allocation' => $alloc,
        ];
    }

    /**
     * Vendors that are not free on the date: a blocked date, or booked through SnapShare for another event that day.
     * @param int[] $vendorIds
     * @return array<int,true>
     */
    public function busyVendorIds(array $vendorIds, ?string $date, int $exceptEventId = 0): array
    {
        if (!$date || !$vendorIds) {
            return [];
        }
        $busy = VendorBlockedDate::whereIn('vendor_id', $vendorIds)->whereDate('date', $date)->pluck('vendor_id')->all();

        $booked = EventVendor::query()
            ->join('events', 'events.id', '=', 'event_vendors.event_id')
            ->whereIn('event_vendors.vendor_id', $vendorIds)
            ->where('event_vendors.status', EventVendor::STATUS_BOOKED)
            ->where('event_vendors.event_id', '!=', $exceptEventId)
            ->whereNull('events.deleted_at')
            ->whereDate('events.starts_at', $date)
            ->pluck('event_vendors.vendor_id')->all();

        $out = [];
        foreach (array_merge($busy, $booked) as $id) {
            $out[(int) $id] = true;
        }

        return $out;
    }

    /** Busy days of one vendor in [from, to] (for the availability calendar). @return string[] Y-m-d */
    public function busyDays(Vendor $v, string $from, string $to, int $exceptEventId = 0): array
    {
        $blocked = VendorBlockedDate::where('vendor_id', $v->id)->whereBetween('date', [$from, $to])
            ->pluck('date')->map(fn ($d) => Carbon::parse($d)->toDateString())->all();
        $booked = EventVendor::query()
            ->join('events', 'events.id', '=', 'event_vendors.event_id')
            ->where('event_vendors.vendor_id', $v->id)
            ->where('event_vendors.status', EventVendor::STATUS_BOOKED)
            ->where('event_vendors.event_id', '!=', $exceptEventId)
            ->whereNull('events.deleted_at')
            ->whereBetween('events.starts_at', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->pluck('events.starts_at')->map(fn ($d) => Carbon::parse($d)->toDateString())->all();

        $days = array_values(array_unique(array_merge($blocked, $booked)));
        sort($days);

        return $days;
    }
}
