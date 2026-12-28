<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Services\Vendors\VendorReference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Fast venue search for the event setup wizard & event details map picker.
 *
 * GET /api/venues/search?q=&bbox=south,west,north,east&region=&guests=&limit=
 */
class VenueSearchController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $categoryId = VendorCategory::where('key', 'venue')->value('id');
        if (!$categoryId) {
            return $this->successResponse('Venues', ['venues' => [], 'total' => 0]);
        }

        $q = trim((string) $request->query('q', ''));
        $region = trim((string) $request->query('region', ''));
        $bboxRaw = trim((string) $request->query('bbox', ''));
        $guests = $request->query('guests');
        $guestsInt = is_numeric($guests) && (int) $guests > 0 ? (int) $guests : null;
        $limit = max(1, min(100, (int) $request->query('limit', 40)));

        $query = Vendor::query()
            ->where('category_id', $categoryId)
            ->where('status', Vendor::STATUS_ACTIVE);

        if ($region !== '' && array_key_exists($region, VendorReference::regions())) {
            $query->where('region', $region);
        }

        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $query->where(function ($sub) use ($like) {
                $sub->where('name', 'like', $like)
                    ->orWhere('city', 'like', $like);
            });
        }

        if ($bboxRaw !== '') {
            $parts = array_map('trim', explode(',', $bboxRaw));
            if (count($parts) === 4 && count(array_filter($parts, 'is_numeric')) === 4) {
                [$south, $west, $north, $east] = array_map('floatval', $parts);
                if ($south <= $north && $west <= $east
                    && $south >= -90.0 && $north <= 90.0
                    && $west >= -180.0 && $east <= 180.0) {
                    $query->whereNotNull('lat')
                        ->whereNotNull('lng')
                        ->whereBetween('lat', [$south, $north])
                        ->whereBetween('lng', [$west, $east]);
                }
            }
        }

        // Order: verified / self-registered venues first, then exact/prefix name matches, then alphabetical.
        $query->orderByRaw(
            'CASE WHEN verified_at IS NOT NULL THEN 0 WHEN listing_source = ? THEN 1 ELSE 2 END',
            [Vendor::LISTING_SELF_REGISTERED]
        );

        if ($q !== '') {
            $prefix = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $query->orderByRaw('CASE WHEN name = ? THEN 0 WHEN name LIKE ? THEN 1 ELSE 2 END', [$q, $prefix]);
        }

        $query->orderBy('name');

        $rows = $query->limit($limit)->get([
            'id', 'name', 'city', 'region', 'lat', 'lng', 'website', 'instagram',
            'capacity_min', 'capacity_max', 'listing_source', 'verified_at',
        ]);

        $regions = VendorReference::regions();
        $venues = $rows->map(function (Vendor $v) use ($regions, $guestsInt): array {
            $fitsGuests = null;
            if ($guestsInt !== null && ($v->capacity_min !== null || $v->capacity_max !== null)) {
                $minOk = $v->capacity_min === null || $guestsInt >= $v->capacity_min;
                $maxOk = $v->capacity_max === null || $guestsInt <= $v->capacity_max;
                $fitsGuests = $minOk && $maxOk;
            }

            return [
                'id' => $v->id,
                'name' => $v->name,
                'city' => $v->city,
                'region' => $v->region,
                'region_name' => $regions[$v->region]['name'] ?? $v->region,
                'lat' => $v->lat,
                'lng' => $v->lng,
                'website' => $v->website,
                'instagram' => $v->instagram,
                'capacity_min' => $v->capacity_min,
                'capacity_max' => $v->capacity_max,
                'verified' => $v->verified_at !== null || $v->listing_source === Vendor::LISTING_SELF_REGISTERED,
                'listing_source' => $v->listing_source,
                'fits_guests' => $fitsGuests,
            ];
        })->values()->all();

        return $this->successResponse('Venues', [
            'venues' => $venues,
            'total' => count($venues),
        ]);
    }
}
