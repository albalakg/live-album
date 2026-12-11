<?php

namespace App\Services\Admin;

use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorClaimRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Admin queue for claim / removal requests on unverified index listings. Every decision goes to admin_audit_logs.
 * Approving a removal suspends the listing (it leaves every host catalog, saved rows stay); approving a claim only marks the request:
 * the admin then finishes the hand-over by editing the vendor (owner, listing_source = self_registered, verified).
 */
class AdminVendorClaimService
{
    public function __construct(private AdminAuditLogger $audit) {}

    public function list(array $f): array
    {
        $q = VendorClaimRequest::query()->with(['vendor.category', 'submitter:id,first_name,last_name,email']);
        foreach (['status', 'type', 'vendor_id'] as $key) {
            if (!empty($f[$key])) {
                $q->where($key, $f[$key]);
            }
        }
        // The open queue is worked oldest first; history newest first.
        ($f['status'] ?? null) === VendorClaimRequest::STATUS_PENDING ? $q->orderBy('id') : $q->orderByDesc('id');

        $page = $q->paginate(min(100, max(1, (int) ($f['per_page'] ?? 25))), ['*'], 'page', max(1, (int) ($f['page'] ?? 1)));
        $counts = VendorClaimRequest::query()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'items' => collect($page->items())->map(fn (VendorClaimRequest $r) => $this->row($r))->values()->all(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            'counts' => $counts,
        ];
    }

    public function approve(User $admin, int $id, ?string $note = null): array
    {
        return $this->review($admin, $id, VendorClaimRequest::STATUS_APPROVED, $note);
    }

    public function reject(User $admin, int $id, ?string $note = null): array
    {
        return $this->review($admin, $id, VendorClaimRequest::STATUS_REJECTED, $note);
    }

    private function review(User $admin, int $id, string $status, ?string $note): array
    {
        $req = VendorClaimRequest::with('vendor.category')->find($id);
        if (!$req) {
            throw new AdminActionException('Request not found', 404);
        }
        if ($req->status !== VendorClaimRequest::STATUS_PENDING) {
            throw new AdminActionException('Request was already reviewed', 409);
        }

        DB::transaction(function () use ($admin, $req, $status, $note) {
            $vendor = $req->vendor;
            $before = ['status' => $req->status, 'vendor_status' => $vendor?->status];

            $req->status = $status;
            $req->reviewed_at = now();
            $req->reviewed_by = $admin->id;
            $req->save();

            $after = ['status' => $status, 'type' => $req->type, 'vendor_status' => $vendor?->status];
            if ($status === VendorClaimRequest::STATUS_APPROVED && $req->type === VendorClaimRequest::TYPE_REMOVAL && $vendor && !$vendor->trashed()) {
                $vendor->status = Vendor::STATUS_SUSPENDED;
                $vendor->rejection_reason = 'בקשת הסרה מבעל העסק';
                $vendor->save();
                $after['vendor_status'] = $vendor->status;
            }
            if ($note) {
                $after['note'] = mb_substr($note, 0, 500);
            }
            $this->audit->record($admin, 'vendor.claim_request.' . $status, 'vendor', $req->vendor_id, $before, $after);
        });

        return $this->row($req->fresh(['vendor.category', 'submitter:id,first_name,last_name,email']));
    }

    private function row(VendorClaimRequest $r): array
    {
        $v = $r->vendor;

        return [
            'id' => $r->id,
            'type' => $r->type,
            'status' => $r->status,
            'contact_name' => $r->contact_name,
            'contact_email' => $r->contact_email,
            'contact_phone' => $r->contact_phone,
            'proof_url' => $r->proof_url,
            'notes' => $r->notes,
            'submitted_by' => $r->submitter ? ['id' => $r->submitter->id, 'name' => trim($r->submitter->first_name . ' ' . $r->submitter->last_name), 'email' => $r->submitter->email] : null,
            'ip_address' => $r->ip_address,
            'vendor' => $v ? [
                'id' => $v->id,
                'name' => $v->name,
                'status' => $v->status,
                'listing_source' => $v->listing_source,
                'category' => $v->category ? ['key' => $v->category->key, 'name' => $v->category->name_he] : null,
                'city' => $v->city,
                'website' => $v->website,
                'instagram' => $v->instagram,
                'public_source_note' => $v->public_source_note,
            ] : null,
            'reviewed_at' => optional($r->reviewed_at)->toIso8601String(),
            'created_at' => optional($r->created_at)->toIso8601String(),
        ];
    }
}
