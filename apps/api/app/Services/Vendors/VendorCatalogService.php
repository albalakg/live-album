<?php

namespace App\Services\Vendors;

use App\Exceptions\SeatingHttpException;
use App\Models\Event;
use App\Models\EventVendor;
use App\Models\EventVendorPrefs;
use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Models\VendorReview;
use App\Services\Events\EventService;
use App\Services\Users\UserService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Host side of the marketplace: discovery inside a signed-in event (recommendations, catalog, vendor page). */
class VendorCatalogService
{
    public function __construct(
        private ?EventService $events = null,
        private ?VendorMatchService $match = null,
    ) {
        $this->events ??= new EventService(new UserService());
        $this->match ??= new VendorMatchService();
    }

    public function assertAccess(int $eventId, int $userId): Event
    {
        return $this->events->assertEventAccess($eventId, $userId);
    }

    public function match(): VendorMatchService
    {
        return $this->match;
    }

    // ───────────────────────── meta + prefs ─────────────────────────

    public function meta(int $eventId, int $userId): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $ctx = $this->match->context($event);

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'event_type' => $event->event_type,
                'starts_at' => $event->starts_at,
            ],
            'context' => $this->publicContext($ctx),
            'categories' => $this->categories()->map(fn (VendorCategory $c) => $c->toCatalogArray())->values()->all(),
            'regions' => collect(VendorReference::regions())->map(fn ($r, $k) => ['key' => $k, 'name' => $r['name'], 'cities' => $r['cities']])->values()->all(),
            'styles' => collect(VendorReference::styles())->map(fn ($n, $k) => ['key' => $k, 'name' => $n])->values()->all(),
            'event_types' => collect(VendorReference::eventTypes())->map(fn ($n, $k) => ['key' => $k, 'name' => $n])->values()->all(),
            'statuses' => (array) config('vendors.event_vendor_statuses'),
            'saved_count' => EventVendor::where('event_id', $event->id)->count(),
        ];
    }

    public function updatePrefs(int $eventId, int $userId, array $data): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $prefs = EventVendorPrefs::firstOrNew(['event_id' => $event->id]);
        foreach (['city', 'region', 'guests', 'budget', 'styles', 'shares'] as $key) {
            if (array_key_exists($key, $data)) {
                $prefs->{$key} = $data[$key];
            }
        }
        if (array_key_exists('city', $data) && !array_key_exists('region', $data)) {
            $prefs->region = VendorReference::regionOfCity($data['city']);
        }
        $prefs->save();

        return $this->publicContext($this->match->context($event));
    }

    public function publicContext(array $ctx): array
    {
        $allocated = 0;
        foreach ($ctx['shares'] as $share) {
            $allocated += $ctx['budget'] ? (int) round($ctx['budget'] * $share) : 0;
        }

        return [
            'event_type' => $ctx['event_type'],
            'event_type_name' => $ctx['event_type_name'],
            'date' => $ctx['date'],
            'city' => $ctx['city'],
            'city_source' => $ctx['city_source'],
            'region' => $ctx['region'],
            'region_name' => $ctx['region_name'],
            'guests' => $ctx['guests'],
            'budget' => $ctx['budget'],
            'vendors_allocation' => $ctx['budget'] ? $allocated : null,
            'styles' => $ctx['styles'],
            'shares' => $ctx['shares'],
            'has_prefs' => $ctx['has_prefs'],
        ];
    }

    /** @return Collection<int,VendorCategory> */
    public function categories(): Collection
    {
        return VendorCategory::where('is_active', true)->orderBy('sort')->orderBy('id')->get();
    }

    // ───────────────────────── discovery ─────────────────────────

    private function activeQuery(): Builder
    {
        return Vendor::active()
            ->whereHas('category', fn (Builder $q) => $q->where('is_active', true))
            ->with(['category', 'areas', 'tags', 'media']);
    }

    /**
     * Plain text search: case-insensitive substring (utf8mb4_unicode_ci) of $term in any text we hold on the vendor:
     * name, tagline, bio, city, region key, website, Instagram, slug, category key / Hebrew name, service-area regions and
     * cities, style / event-type tags (keys and Hebrew names), package names and features, media captions.
     * Hebrew region / style / event-type names are mapped to their keys. Contact details (phone, email) are not searched.
     * Grouped as one OR block, so it combines with the other filters via AND.
     */
    private function applyTextSearch(Builder $q, string $term): void
    {
        $like = '%' . addcslashes($term, '\\%_') . '%';
        $contains = fn (?string $haystack) => $haystack !== null && mb_stripos($haystack, $term) !== false;
        $regionKeys = [];
        foreach (VendorReference::regions() as $key => $info) {
            if ($contains((string) $key) || $contains($info['name'] ?? null)) {
                $regionKeys[] = (string) $key;
            }
        }
        $styleKeys = array_keys(array_filter(VendorReference::styles(), fn ($name, $key) => $contains((string) $key) || $contains((string) $name), ARRAY_FILTER_USE_BOTH));
        $typeKeys = array_keys(array_filter(VendorReference::eventTypes(), fn ($name, $key) => $contains((string) $key) || $contains((string) $name), ARRAY_FILTER_USE_BOTH));

        $q->where(function (Builder $w) use ($like, $regionKeys, $styleKeys, $typeKeys) {
            foreach (['name', 'tagline', 'bio', 'city', 'region', 'website', 'instagram', 'slug'] as $col) {
                $w->orWhere($col, 'like', $like);
            }
            $w->orWhereHas('category', fn (Builder $c) => $c->where('key', 'like', $like)->orWhere('name_he', 'like', $like));
            $w->orWhereHas('areas', function (Builder $a) use ($like, $regionKeys) {
                $a->where('city', 'like', $like)->orWhere('region', 'like', $like);
                if ($regionKeys) {
                    $a->orWhereIn('region', $regionKeys);
                }
            });
            if ($regionKeys) {
                $w->orWhereIn('region', $regionKeys);
            }
            $w->orWhereHas('tags', function (Builder $t) use ($like, $styleKeys, $typeKeys) {
                $t->where('value', 'like', $like);
                if ($styleKeys) {
                    $t->orWhere(fn (Builder $x) => $x->where('kind', 'style')->whereIn('value', $styleKeys));
                }
                if ($typeKeys) {
                    $t->orWhere(fn (Builder $x) => $x->where('kind', 'event_type')->whereIn('value', $typeKeys));
                }
            });
            $w->orWhereHas('packages', fn (Builder $p) => $p->where('name', 'like', $like)->orWhere('features', 'like', $like));
            $w->orWhereHas('media', fn (Builder $m) => $m->where('caption', 'like', $like));
        });
    }

    /** Price tier 1-3 inside each category (terciles of price_from among active vendors). @return array<int,int> */
    private function tiers(): array
    {
        $rows = Vendor::active()->whereNotNull('price_from')->where('price_on_request', false)
            ->get(['id', 'category_id', 'price_from'])->groupBy('category_id');
        $out = [];
        foreach ($rows as $list) {
            $prices = $list->pluck('price_from')->sort()->values();
            $n = $prices->count();
            $lo = $prices[(int) floor($n / 3)] ?? 0;
            $hi = $prices[(int) floor(2 * $n / 3)] ?? 0;
            foreach ($list as $v) {
                $out[$v->id] = $n < 3 ? 2 : ($v->price_from < $lo ? 1 : ($v->price_from < $hi ? 2 : 3));
            }
        }

        return $out;
    }

    /** @return array<int,EventVendor> vendor_id => row */
    private function mineMap(int $eventId): array
    {
        return EventVendor::where('event_id', $eventId)->get()->keyBy('vendor_id')->all();
    }

    public function recommendations(int $eventId, int $userId): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $ctx = $this->match->context($event);
        $vendors = $this->activeQuery()->get();
        $busy = $this->match->busyVendorIds($vendors->pluck('id')->all(), $ctx['date'], $event->id);
        $mine = $this->mineMap($event->id);
        $tiers = $this->tiers();
        $min = (int) config('vendors.recommend_min_score', 40);
        $per = (int) config('vendors.recommend_per_category', 3);

        $byCat = [];
        $hiddenBusy = 0;
        foreach ($vendors as $v) {
            $s = $this->match->score($v, $ctx);
            if (!$s['eligible'] || $s['total'] < $min) {
                continue;
            }
            if (isset($busy[$v->id])) {
                $hiddenBusy++;
                continue;
            }
            $byCat[$v->category->key][] = ['v' => $v, 's' => $s];
        }

        $cats = $this->categories()->keyBy('key');
        $order = $cats->keys()->sortByDesc(fn ($k) => (float) ($ctx['shares'][$k] ?? 0))->values();
        $sections = [];
        $cheapestSum = 0;
        $savedCats = collect($mine)->map(fn ($m) => $vendors->firstWhere('id', $m->vendor_id)?->category?->key)->filter()->unique();
        foreach ($order as $key) {
            if (empty($byCat[$key])) {
                continue;
            }
            usort($byCat[$key], fn ($a, $b) => [$b['s']['total'], $b['v']->rating_avg] <=> [$a['s']['total'], $a['v']->rating_avg]);
            $top = array_slice($byCat[$key], 0, $per);
            $first = $top[0]['s']['estimate'] ?? null;
            $cheapestSum += (int) $first;
            $sections[] = [
                'category' => $cats[$key]->toCatalogArray(),
                'allocation' => $this->match->allocation($key, $ctx),
                'share' => (float) ($ctx['shares'][$key] ?? 0),
                'total' => count($byCat[$key]),
                'vendors' => array_map(fn ($row) => VendorPresenter::card($row['v'], $row['s'], false, $mine[$row['v']->id] ?? null, $tiers[$row['v']->id] ?? null), $top),
            ];
        }

        return [
            'context' => $this->publicContext($ctx),
            'stats' => [
                'budget' => $ctx['budget'],
                'vendors_allocation' => $this->publicContext($ctx)['vendors_allocation'],
                'top_picks_estimate' => $cheapestSum,
                'categories_total' => $cats->count(),
                'categories_with_saved' => $savedCats->count(),
                'hidden_busy' => $hiddenBusy,
            ],
            'sections' => $sections,
        ];
    }

    /**
     * Filters: category, region, city, q, min_rating, max_price, tiers[], style, event_type, guests, hide_busy, sort, page, per_page.
     */
    public function catalog(int $eventId, int $userId, array $f): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $ctx = $this->match->context($event);
        if (!empty($f['guests'])) {
            $ctx['guests'] = (int) $f['guests'];
        }
        if (!empty($f['style'])) {
            $ctx['styles'] = [(string) $f['style']];
        }

        $q = $this->activeQuery();
        if (!empty($f['category']) && $f['category'] !== 'all') {
            $q->whereHas('category', fn (Builder $c) => $c->where('key', $f['category']));
        }
        if (!empty($f['region']) && $f['region'] !== 'all') {
            $region = (string) $f['region'];
            $q->where(fn (Builder $w) => $w->where('region', $region)->orWhereHas('areas', fn (Builder $a) => $a->where('region', $region)));
        }
        $term = mb_substr(trim((string) ($f['q'] ?? '')), 0, 100);
        if ($term !== '') {
            $this->applyTextSearch($q, $term);
        }
        if (!empty($f['min_rating'])) {
            $q->where('rating_avg', '>=', (float) $f['min_rating']);
        }
        if (!empty($f['max_price'])) {
            $q->where('price_on_request', false)->whereNotNull('price_from')->where('price_from', '<=', (int) $f['max_price']);
        }
        if (!empty($f['style'])) {
            $q->whereHas('tags', fn (Builder $t) => $t->where('kind', 'style')->where('value', $f['style']));
        }
        if (!empty($f['event_type'])) {
            $q->whereHas('tags', fn (Builder $t) => $t->where('kind', 'event_type')->where('value', $f['event_type']));
        }
        if (!empty($f['guests'])) {
            $g = (int) $f['guests'];
            $q->where(fn (Builder $w) => $w->whereNull('capacity_max')->orWhere('capacity_max', '>=', $g))
                ->where(fn (Builder $w) => $w->whereNull('capacity_min')->orWhere('capacity_min', '<=', $g));
        }

        $vendors = $q->get();
        $tiers = $this->tiers();
        $wantTiers = array_map('intval', (array) ($f['tiers'] ?? []));
        if ($wantTiers) {
            $vendors = $vendors->filter(fn (Vendor $v) => isset($tiers[$v->id]) && in_array($tiers[$v->id], $wantTiers, true))->values();
        }

        $busy = $this->match->busyVendorIds($vendors->pluck('id')->all(), $ctx['date'], $event->id);
        $busyCount = count($busy);
        if (!empty($f['hide_busy'])) {
            $vendors = $vendors->reject(fn (Vendor $v) => isset($busy[$v->id]))->values();
        }

        $mine = $this->mineMap($event->id);
        $rows = $vendors->map(fn (Vendor $v) => ['v' => $v, 's' => $this->match->score($v, $ctx)])->all();
        $sort = (string) ($f['sort'] ?? 'match');
        usort($rows, function ($a, $b) use ($sort) {
            $pa = $a['v']->price_on_request ? PHP_INT_MAX : (int) ($a['v']->price_from ?? PHP_INT_MAX);
            $pb = $b['v']->price_on_request ? PHP_INT_MAX : (int) ($b['v']->price_from ?? PHP_INT_MAX);

            return match ($sort) {
                'rating' => [$b['v']->rating_avg, $b['v']->rating_count] <=> [$a['v']->rating_avg, $a['v']->rating_count],
                'price_asc' => $pa <=> $pb,
                'price_desc' => ($b['v']->price_on_request ? -1 : (int) $b['v']->price_from) <=> ($a['v']->price_on_request ? -1 : (int) $a['v']->price_from),
                default => [$b['s']['total'], $b['v']->rating_avg] <=> [$a['s']['total'], $a['v']->rating_avg],
            };
        });

        $per = max(6, min(60, (int) ($f['per_page'] ?? 24)));
        $page = max(1, (int) ($f['page'] ?? 1));
        $total = count($rows);
        $slice = array_slice($rows, ($page - 1) * $per, $per);

        return [
            'context' => $this->publicContext($ctx),
            'total' => $total,
            'page' => $page,
            'per_page' => $per,
            'last_page' => max(1, (int) ceil($total / $per)),
            'busy_count' => $busyCount,
            'vendors' => array_map(fn ($r) => VendorPresenter::card($r['v'], $r['s'], isset($busy[$r['v']->id]), $mine[$r['v']->id] ?? null, $tiers[$r['v']->id] ?? null), $slice),
        ];
    }

    public function findActive(int $vendorId): Vendor
    {
        $v = $this->activeQuery()->with(['packages'])->find($vendorId);
        if (!$v) {
            throw new SeatingHttpException('Vendor not found', 404);
        }

        return $v;
    }

    public function show(int $eventId, int $userId, int $vendorId): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $ctx = $this->match->context($event);
        $v = $this->findActive($vendorId);
        $score = $this->match->score($v, $ctx);
        $busy = isset($this->match->busyVendorIds([$v->id], $ctx['date'], $event->id)[$v->id]);
        $mine = EventVendor::where('event_id', $event->id)->where('vendor_id', $v->id)->first();
        $tiers = $this->tiers();

        $from = Carbon::today()->startOfMonth();
        if ($ctx['date']) {
            $from = Carbon::parse($ctx['date'])->startOfMonth();
        }
        $to = $from->copy()->addMonths(3)->subDay();

        $reviews = VendorReview::where('vendor_id', $v->id)->where('status', 'published')
            ->latest()->limit(6)->get()->map(fn ($r) => VendorPresenter::review($r))->all();

        $styleNames = VendorReference::styles();
        $typeNames = VendorReference::eventTypes();

        return [
            'context' => $this->publicContext($ctx),
            'vendor' => array_merge(VendorPresenter::card($v, $score, $busy, $mine, $tiers[$v->id] ?? null), [
                'bio' => $v->bio,
                'years_active' => $v->years_active,
                'response_hours' => $v->response_hours,
                'capacity_min' => $v->capacity_min,
                'capacity_max' => $v->capacity_max,
                'phone' => $v->phone,
                'whatsapp' => $v->whatsapp,
                'website' => $v->website,
                'instagram' => $v->instagram,
                'areas' => collect($v->servedRegions())->map(fn ($r) => ['key' => $r, 'name' => VendorReference::regionName($r)])->values()->all(),
                'styles' => collect($v->tagValues('style'))->map(fn ($s) => ['key' => $s, 'name' => $styleNames[$s] ?? $s])->values()->all(),
                'event_types' => collect($v->tagValues('event_type'))->map(fn ($t) => ['key' => $t, 'name' => $typeNames[$t] ?? $t])->values()->all(),
                'packages' => $v->packages->map(fn ($p) => VendorPresenter::package($p))->values()->all(),
                'media' => $v->media->map(fn ($m) => ['path' => $m->path, 'caption' => $m->caption])->values()->all(),
                'review_items' => $reviews,
            ]),
            'score' => $score,
            'availability' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'busy_days' => $this->match->busyDays($v, $from->toDateString(), $to->toDateString(), $event->id),
                'event_date' => $ctx['date'],
            ],
        ];
    }
}
