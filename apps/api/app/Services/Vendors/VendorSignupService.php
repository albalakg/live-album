<?php

namespace App\Services\Vendors;

use App\Exceptions\SeatingHttpException;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorCategory;

/**
 * Closed catalog: a signed-in user can ask to join. The request lands as a pending vendor that only an admin
 * can make active (apps/admin → ספקים → ממתינים לאישור). The vendor owner can fix the request while it is pending.
 */
class VendorSignupService
{
    public const MAX_OPEN_REQUESTS = 3;

    public function __construct(private ?VendorWriter $writer = null)
    {
        $this->writer ??= new VendorWriter();
    }

    /** Categories, regions and the signup flag for the public apply form. */
    public function dashboard(User $user): array
    {
        return [
            'signup_enabled' => (bool) config('vendors.signup_enabled'),
            'items' => $this->mine($user),
            'categories' => VendorCategory::query()->where('is_active', true)->orderBy('sort')
                ->get()->map(fn ($c) => $c->toCatalogArray())->values()->all(),
            'regions' => collect(VendorReference::regions())->map(fn ($r, $k) => ['key' => $k, 'name' => $r['name'], 'cities' => $r['cities'] ?? []])->values()->all(),
            'styles' => collect(VendorReference::styles())->map(fn ($n, $k) => ['key' => $k, 'name' => $n])->values()->all(),
            'event_types' => collect(VendorReference::eventTypes())->map(fn ($n, $k) => ['key' => $k, 'name' => $n])->values()->all(),
        ];
    }

    public function mine(User $user): array
    {
        return Vendor::where('owner_user_id', $user->id)->with('category')->orderByDesc('id')->get()
            ->map(fn (Vendor $v) => [
                'id' => $v->id,
                'name' => $v->name,
                'category' => $v->category?->name_he,
                'status' => $v->status,
                'rejection_reason' => $v->status === Vendor::STATUS_REJECTED ? $v->rejection_reason : null,
                'submitted_at' => optional($v->submitted_at)->toIso8601String(),
            ])->values()->all();
    }

    public function apply(User $user, array $data): array
    {
        if (!config('vendors.signup_enabled')) {
            throw new SeatingHttpException('Vendor requests are closed', 403);
        }
        $open = Vendor::where('owner_user_id', $user->id)->whereIn('status', [Vendor::STATUS_PENDING, Vendor::STATUS_DRAFT])->count();
        if ($open >= self::MAX_OPEN_REQUESTS) {
            throw new SeatingHttpException('Too many open requests', 429);
        }
        $v = $this->writer->save(null, $data, [
            'owner_user_id' => $user->id,
            'status' => Vendor::STATUS_PENDING,
            'source' => 'signup',
            'submitted_at' => now(),
            'is_demo' => false,
        ]);

        return ['id' => $v->id, 'status' => $v->status];
    }

    public function update(User $user, Vendor $vendor, array $data): array
    {
        $v = $this->writer->save($vendor, $data, ['submitted_at' => now()]);

        return ['id' => $v->id, 'status' => $v->status];
    }
}
