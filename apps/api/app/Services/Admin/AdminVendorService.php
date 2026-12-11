<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\EventVendor;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Models\VendorInquiry;
use App\Services\Vendors\VendorReference;
use App\Services\Vendors\VendorWriter;
use Illuminate\Database\Eloquent\Builder;

/** Admin side of the closed vendor catalog: CRUD and the approval queue. Every change is written to admin_audit_logs. */
class AdminVendorService
{
    public function __construct(private AdminAuditLogger $audit, private ?VendorWriter $writer = null)
    {
        $this->writer ??= new VendorWriter();
    }

    public function list(array $f): array
    {
        $q = Vendor::query()->with(['category', 'owner:id,first_name,last_name,email']);
        if (($s = trim((string) ($f['q'] ?? ''))) !== '') {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(function (Builder $w) use ($s, $like) {
                if (ctype_digit($s)) {
                    $w->orWhere('id', (int) $s);
                }
                $w->orWhere('name', 'like', $like)->orWhere('city', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like);
            });
        }
        if (!empty($f['status'])) {
            $q->where('status', $f['status']);
        }
        if (!empty($f['category'])) {
            $q->whereHas('category', fn (Builder $c) => $c->where('key', $f['category']));
        }
        if (!empty($f['listing_source'])) {
            $q->where('listing_source', $f['listing_source']);
        }
        if (isset($f['demo']) && $f['demo'] !== '') {
            $q->where('is_demo', (bool) $f['demo']);
        }
        ($f['status'] ?? null) === Vendor::STATUS_PENDING
            ? $q->orderBy('submitted_at')->orderBy('id')
            : $q->orderByDesc('id');

        $page = $q->paginate(min(100, max(1, (int) ($f['per_page'] ?? 25))), ['*'], 'page', max(1, (int) ($f['page'] ?? 1)));

        $counts = Vendor::query()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'items' => collect($page->items())->map(fn (Vendor $v) => $this->row($v))->values()->all(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            'counts' => $counts,
        ];
    }

    public function meta(): array
    {
        return [
            'categories' => VendorCategory::orderBy('sort')->get()->map(fn ($c) => $c->toCatalogArray())->values()->all(),
            'regions' => collect(VendorReference::regions())->map(fn ($r, $k) => ['key' => $k, 'name' => $r['name']])->values()->all(),
            'styles' => collect(VendorReference::styles())->map(fn ($n, $k) => ['key' => $k, 'name' => $n])->values()->all(),
            'event_types' => collect(VendorReference::eventTypes())->map(fn ($n, $k) => ['key' => $k, 'name' => $n])->values()->all(),
            'statuses' => (array) config('vendors.vendor_statuses'),
        ];
    }

    private function row(Vendor $v): array
    {
        return [
            'id' => $v->id,
            'name' => $v->name,
            'category' => $v->category ? ['key' => $v->category->key, 'name' => $v->category->name_he] : null,
            'city' => $v->city,
            'region' => $v->region,
            'region_name' => VendorReference::regionName($v->region),
            'status' => $v->status,
            'source' => $v->source,
            'listing_source' => $v->listing_source ?: Vendor::LISTING_SELF_REGISTERED,
            'is_demo' => (bool) $v->is_demo,
            'verified' => $v->verified_at !== null,
            'price_from' => $v->price_from,
            'price_on_request' => (bool) $v->price_on_request,
            'price_unit' => $v->price_unit,
            'rating' => $v->rating_count ? round((float) $v->rating_avg, 1) : null,
            'reviews' => (int) $v->rating_count,
            'phone' => $v->phone,
            'owner' => $v->owner ? ['id' => $v->owner->id, 'name' => trim($v->owner->first_name . ' ' . $v->owner->last_name), 'email' => $v->owner->email] : null,
            'submitted_at' => optional($v->submitted_at)->toIso8601String(),
            'created_at' => optional($v->created_at)->toIso8601String(),
        ];
    }

    public function find(int $id): Vendor
    {
        $v = Vendor::with(['category', 'areas', 'tags', 'packages', 'blockedDates', 'media', 'owner:id,first_name,last_name,email'])->find($id);
        if (!$v) {
            throw new AdminActionException('Vendor not found', 404);
        }

        return $v;
    }

    public function detail(int $id): array
    {
        $v = $this->find($id);
        $audit = AdminAuditLog::with('admin:id,first_name,last_name,email')
            ->where('target_type', 'vendor')->where('target_id', $v->id)
            ->orderByDesc('id')->limit(30)->get()
            ->map(fn ($log) => AdminAuditLogger::format($log))->values()->all();

        return [
            'vendor' => $this->full($v),
            'usage' => [
                'events' => EventVendor::where('vendor_id', $v->id)->count(),
                'booked' => EventVendor::where('vendor_id', $v->id)->where('status', EventVendor::STATUS_BOOKED)->count(),
                'inquiries' => VendorInquiry::where('vendor_id', $v->id)->count(),
            ],
            'audit' => $audit,
        ];
    }

    private function full(Vendor $v): array
    {
        return $this->row($v) + [
            'tagline' => $v->tagline,
            'bio' => $v->bio,
            'whatsapp' => $v->whatsapp,
            'email' => $v->email,
            'website' => $v->website,
            'instagram' => $v->instagram,
            'capacity_min' => $v->capacity_min,
            'capacity_max' => $v->capacity_max,
            'years_active' => $v->years_active,
            'response_hours' => $v->response_hours,
            'rejection_reason' => $v->rejection_reason,
            'public_source_note' => $v->public_source_note,
            'pending_claim_requests' => $v->claimRequests()->where('status', 'pending')->count(),
            'areas' => $v->areas->pluck('region')->unique()->values()->all(),
            'styles' => $v->tags->where('kind', 'style')->pluck('value')->values()->all(),
            'event_types' => $v->tags->where('kind', 'event_type')->pluck('value')->values()->all(),
            'packages' => $v->packages->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'price' => $p->price, 'price_on_request' => (bool) $p->price_on_request,
                'unit' => $p->unit, 'features' => (array) $p->features,
            ])->values()->all(),
            'blocked_dates' => $v->blockedDates->map(fn ($d) => $d->date->toDateString())->sort()->values()->all(),
            'approved_at' => optional($v->approved_at)->toIso8601String(),
        ];
    }

    private function snapshot(Vendor $v): array
    {
        return [
            'name' => $v->name, 'status' => $v->status, 'category_id' => $v->category_id, 'city' => $v->city,
            'price_from' => $v->price_from, 'price_on_request' => (bool) $v->price_on_request, 'phone' => $v->phone,
            'verified' => $v->verified_at !== null,
            'listing_source' => $v->listing_source,
        ];
    }

    public function create(User $admin, array $data): array
    {
        $status = $data['status'] ?? Vendor::STATUS_ACTIVE;
        $v = $this->writer->save(null, $data, [
            'status' => $status,
            'source' => 'admin',
            'verified_at' => !empty($data['verified']) ? now() : null,
        ] + $this->listingFields($data) + [
            'approved_at' => $status === Vendor::STATUS_ACTIVE ? now() : null,
            'approved_by' => $status === Vendor::STATUS_ACTIVE ? $admin->id : null,
        ]);
        $this->audit->record($admin, 'vendor.create', 'vendor', $v->id, null, $this->snapshot($v));

        return $this->detail($v->id);
    }

    public function update(User $admin, int $id, array $data): array
    {
        $v = $this->find($id);
        $before = $this->snapshot($v);
        $system = [];
        if (array_key_exists('verified', $data)) {
            $system['verified_at'] = $data['verified'] ? ($v->verified_at ?? now()) : null;
        }
        $system += $this->listingFields($data);
        $v = $this->writer->save($v, $data, $system);
        [$b, $a] = AdminAuditLogger::diff($before, $this->snapshot($v));
        $a['fields'] = array_values(array_keys($data));
        $this->audit->record($admin, 'vendor.update', 'vendor', $v->id, $b, $a);

        return $this->detail($v->id);
    }

    /** listing_source / public_source_note are admin-only: the public signup request never carries them. */
    private function listingFields(array $data): array
    {
        $out = [];
        foreach (['listing_source', 'public_source_note'] as $key) {
            if (array_key_exists($key, $data)) {
                $out[$key] = $data[$key] ?? ($key === 'listing_source' ? Vendor::LISTING_SELF_REGISTERED : null);
            }
        }

        return $out;
    }

    public function setStatus(User $admin, int $id, string $status, ?string $reason = null): array
    {
        $v = $this->find($id);
        $before = $this->snapshot($v);
        if ($v->status === $status) {
            throw new AdminActionException('Vendor already has this status', 409);
        }
        $v->status = $status;
        if ($status === Vendor::STATUS_ACTIVE) {
            $v->approved_at = now();
            $v->approved_by = $admin->id;
            $v->rejection_reason = null;
        }
        if ($status === Vendor::STATUS_REJECTED || $status === Vendor::STATUS_SUSPENDED) {
            $v->rejection_reason = $reason ? mb_substr($reason, 0, 500) : null;
        }
        $v->save();
        $this->audit->record($admin, 'vendor.status', 'vendor', $v->id, $before, $this->snapshot($v) + ($reason ? ['reason' => $reason] : []));

        return $this->detail($v->id);
    }

    public function destroy(User $admin, int $id): array
    {
        $v = $this->find($id);
        $before = $this->snapshot($v);
        $v->delete(); // soft delete: hosts who saved it keep the row
        $this->audit->record($admin, 'vendor.delete', 'vendor', $id, $before, null);

        return ['deleted' => true, 'id' => $id];
    }
}
