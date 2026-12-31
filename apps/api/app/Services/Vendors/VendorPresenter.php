<?php

namespace App\Services\Vendors;

use App\Models\EventVendor;
use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Models\VendorPackage;
use App\Models\VendorReview;

/** JSON shapes for the host UI. Contact details appear only on the vendor page, never in lists or AI prompts. */
class VendorPresenter
{
    public static function card(Vendor $v, ?array $score, bool $busy, ?EventVendor $mine, ?int $tier = null): array
    {
        $cat = $v->category;

        return [
            'id' => $v->id,
            'slug' => $v->slug,
            'name' => $v->name,
            'tagline' => $v->tagline,
            'category' => $cat ? ['key' => $cat->key, 'name' => $cat->name_he, 'icon' => $cat->icon, 'color' => $cat->color] : null,
            'city' => $v->city,
            'region' => $v->region,
            'region_name' => VendorReference::regionName($v->region),
            'price_from' => $v->price_on_request ? null : $v->price_from,
            'price_on_request' => (bool) $v->price_on_request,
            'price_unit' => $v->price_unit,
            'tier' => $tier,
            'rating' => $v->rating_count ? round((float) $v->rating_avg, 1) : null,
            'reviews' => (int) $v->rating_count,
            'verified' => !$v->isIndexListing() && $v->verified_at !== null,
            'listing_source' => $v->listing_source ?: Vendor::LISTING_SELF_REGISTERED,
            'is_index_listing' => $v->isIndexListing(),
            'featured' => !$v->isIndexListing() && $v->isFeatured(),
            'is_demo' => (bool) $v->is_demo,
            'cover' => optional($v->media->first())->path,
            'match' => $score ? [
                'total' => $score['total'],
                'reasons' => $score['reasons'],
                'estimate' => $score['estimate'],
                'allocation' => $score['allocation'],
            ] : null,
            'busy' => $busy,
            'mine' => $mine ? ['id' => $mine->id, 'status' => $mine->status] : null,
        ];
    }

    public static function package(VendorPackage $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'price' => $p->price_on_request ? null : $p->price,
            'price_on_request' => (bool) $p->price_on_request,
            'unit' => $p->unit,
            'features' => array_values(array_slice((array) $p->features, 0, 3)),
        ];
    }

    public static function review(VendorReview $r): array
    {
        return [
            'id' => $r->id,
            'rating' => (int) $r->rating,
            'text' => $r->text,
            'author' => $r->author_label ?: 'מארח/ת ב-SnapShare',
            'date' => optional($r->created_at)->toDateString(),
        ];
    }

    public static function mine(
        EventVendor $ev,
        array $ctx,
        VendorMatchService $match,
        ?array $taskCounts = null,
        ?array $categoriesByKey = null
    ): array {
        $v = $ev->vendor;
        $estimate = $ev->agreed_price ?? $ev->est_price;
        if ($estimate === null && $v) {
            $estimate = $match->estimate($v, $ctx, $ev->package?->price_on_request ? null : $ev->package?->price);
        }

        $vendorData = null;
        if ($ev->is_private) {
            $catObj = null;
            if ($ev->custom_category_key) {
                $c = $categoriesByKey[$ev->custom_category_key]
                    ?? VendorCategory::where('key', $ev->custom_category_key)->first();
                if ($c) {
                    $catObj = ['key' => $c->key, 'name' => $c->name_he, 'icon' => $c->icon, 'color' => $c->color];
                }
            }
            $vendorData = [
                'id' => null,
                'name' => (string) $ev->custom_name,
                'city' => $ev->custom_city,
                'phone' => $ev->custom_phone,
                'status' => 'private',
                'price_on_request' => false,
                'is_demo' => false,
                'is_private' => true,
                'listing_source' => 'private',
                'is_index_listing' => false,
                'category' => $catObj,
            ];
        } elseif ($v) {
            $vendorData = [
                'id' => $v->id,
                'name' => $v->name,
                'city' => $v->city,
                'phone' => $v->phone,
                'status' => $v->status,
                'price_on_request' => (bool) $v->price_on_request,
                'is_demo' => (bool) $v->is_demo,
                'is_private' => false,
                'listing_source' => $v->listing_source ?: Vendor::LISTING_SELF_REGISTERED,
                'is_index_listing' => $v->isIndexListing(),
                'category' => $v->category
                    ? ['key' => $v->category->key, 'name' => $v->category->name_he, 'icon' => $v->category->icon, 'color' => $v->category->color]
                    : null,
            ];
        }

        return [
            'id' => $ev->id,
            'is_private' => (bool) $ev->is_private,
            'name' => $ev->displayName(),
            'status' => $ev->status,
            'est_price' => $ev->est_price,
            'agreed_price' => $ev->agreed_price,
            'estimate' => $estimate,
            'notes' => $ev->notes,
            'package' => $ev->package ? self::package($ev->package) : null,
            'budget_expense_id' => $ev->budget_expense_id,
            'booked_at' => optional($ev->booked_at)->toIso8601String(),
            'updated_at' => optional($ev->updated_at)->toIso8601String(),
            'task_counts' => $taskCounts ?? ['total' => 0, 'done' => 0, 'open' => 0, 'late' => 0],
            'vendor' => $vendorData,
        ];
    }
}
