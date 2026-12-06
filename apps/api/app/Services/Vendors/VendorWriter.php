<?php

namespace App\Services\Vendors;

use App\Models\Vendor;
use App\Models\VendorArea;
use App\Models\VendorBlockedDate;
use App\Models\VendorCategory;
use App\Models\VendorPackage;
use App\Models\VendorTag;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Writes a vendor and its children (areas, tags, packages, blocked dates) from validated input. */
class VendorWriter
{
    private const SCALARS = [
        'name', 'tagline', 'bio', 'phone', 'whatsapp', 'email', 'website', 'instagram', 'city', 'region', 'lat', 'lng',
        'price_from', 'price_on_request', 'price_unit', 'capacity_min', 'capacity_max', 'years_active', 'response_hours',
    ];

    public function save(?Vendor $vendor, array $data, array $system = []): Vendor
    {
        return DB::transaction(function () use ($vendor, $data, $system) {
            $vendor ??= new Vendor();
            foreach (self::SCALARS as $key) {
                if (array_key_exists($key, $data)) {
                    $vendor->{$key} = $data[$key];
                }
            }
            if (array_key_exists('category', $data)) {
                $vendor->category_id = VendorCategory::where('key', $data['category'])->value('id') ?? $vendor->category_id;
            }
            if (array_key_exists('city', $data) && !array_key_exists('region', $data)) {
                $vendor->region = VendorReference::regionOfCity($data['city']) ?? $vendor->region;
            }
            if (!$vendor->price_unit && $vendor->category_id) {
                $vendor->price_unit = VendorCategory::find($vendor->category_id)?->price_unit ?? Vendor::UNIT_EVENT;
            }
            if ($vendor->price_on_request) {
                $vendor->price_from = $vendor->price_from ?: null;
            }
            foreach ($system as $k => $v) {
                $vendor->{$k} = $v;
            }
            if (!$vendor->slug) {
                $vendor->slug = $this->uniqueSlug((string) $vendor->name);
            }
            $vendor->save();

            if (array_key_exists('areas', $data)) {
                VendorArea::where('vendor_id', $vendor->id)->delete();
                foreach (array_unique((array) $data['areas']) as $region) {
                    if (array_key_exists((string) $region, VendorReference::regions())) {
                        VendorArea::create(['vendor_id' => $vendor->id, 'region' => $region, 'city' => null]);
                    }
                }
            }
            foreach (['event_types' => 'event_type', 'styles' => 'style'] as $field => $kind) {
                if (!array_key_exists($field, $data)) {
                    continue;
                }
                VendorTag::where('vendor_id', $vendor->id)->where('kind', $kind)->delete();
                $allowed = $kind === 'style' ? VendorReference::styles() : VendorReference::eventTypes();
                foreach (array_unique((array) $data[$field]) as $value) {
                    if (array_key_exists((string) $value, $allowed)) {
                        VendorTag::create(['vendor_id' => $vendor->id, 'kind' => $kind, 'value' => $value]);
                    }
                }
            }
            if (array_key_exists('packages', $data)) {
                $keep = [];
                foreach (array_values((array) $data['packages']) as $i => $p) {
                    $attrs = [
                        'vendor_id' => $vendor->id,
                        'name' => mb_substr((string) ($p['name'] ?? 'חבילה'), 0, 120),
                        'price' => isset($p['price']) && $p['price'] !== '' ? (int) $p['price'] : null,
                        'price_on_request' => (bool) ($p['price_on_request'] ?? false),
                        'unit' => in_array($p['unit'] ?? null, [Vendor::UNIT_EVENT, Vendor::UNIT_HEAD], true) ? $p['unit'] : $vendor->price_unit,
                        'features' => array_values(array_slice(array_filter(array_map('strval', (array) ($p['features'] ?? []))), 0, 3)),
                        'sort' => $i,
                    ];
                    $pkg = !empty($p['id']) ? VendorPackage::where('vendor_id', $vendor->id)->find((int) $p['id']) : null;
                    $pkg ? $pkg->update($attrs) : ($pkg = VendorPackage::create($attrs));
                    $keep[] = $pkg->id;
                }
                VendorPackage::where('vendor_id', $vendor->id)->whereNotIn('id', $keep ?: [0])->delete();
            }
            if (array_key_exists('blocked_dates', $data)) {
                VendorBlockedDate::where('vendor_id', $vendor->id)->delete();
                foreach (array_unique((array) $data['blocked_dates']) as $d) {
                    VendorBlockedDate::create(['vendor_id' => $vendor->id, 'date' => $d, 'reason' => null]);
                }
            }

            return $vendor->fresh(['category', 'areas', 'tags', 'packages', 'blockedDates', 'media']);
        });
    }

    /** Latin names slug normally; Hebrew names (Str::slug gives "") get a short random slug. */
    public function uniqueSlug(string $name): string
    {
        $base = mb_substr(Str::slug($name), 0, 120);
        if ($base === '') {
            $base = 'v-' . Str::lower(Str::random(8));
        }
        $slug = $base;
        $i = 1;
        while (Vendor::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base . '-' . (++$i);
        }

        return $slug;
    }
}
