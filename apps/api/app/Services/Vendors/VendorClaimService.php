<?php

namespace App\Services\Vendors;

use App\Exceptions\SeatingHttpException;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorClaimRequest;

/**
 * Owner side of an unverified index listing: "this is my business, let me take it over" or "please remove it".
 * The request is only stored for an admin. The server never emails the vendor or anyone else because of it.
 */
class VendorClaimService
{
    public function submit(int $vendorId, array $data, ?User $user, ?string $ip): array
    {
        $vendor = Vendor::active()->where('listing_source', Vendor::LISTING_PUBLIC_INDEX)->find($vendorId);
        if (!$vendor) {
            throw new SeatingHttpException('Vendor not found', 404);
        }

        $email = mb_strtolower(trim((string) $data['contact_email']));

        // Same sender asking twice for the same thing: keep one open request instead of flooding the admin queue.
        $existing = VendorClaimRequest::where('vendor_id', $vendor->id)
            ->where('type', $data['type'])
            ->where('contact_email', $email)
            ->where('status', VendorClaimRequest::STATUS_PENDING)
            ->first();
        if ($existing) {
            return ['id' => $existing->id, 'type' => $existing->type, 'status' => $existing->status, 'duplicate' => true];
        }

        $req = VendorClaimRequest::create([
            'vendor_id' => $vendor->id,
            'type' => $data['type'],
            'contact_name' => mb_substr(trim((string) $data['contact_name']), 0, 120),
            'contact_email' => $email,
            'contact_phone' => isset($data['contact_phone']) && trim((string) $data['contact_phone']) !== '' ? trim((string) $data['contact_phone']) : null,
            'proof_url' => isset($data['proof_url']) && trim((string) $data['proof_url']) !== '' ? mb_substr(trim((string) $data['proof_url']), 0, 255) : null,
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            'status' => VendorClaimRequest::STATUS_PENDING,
            'submitted_by_user_id' => $user?->id,
            'ip_address' => $ip,
        ]);

        return ['id' => $req->id, 'type' => $req->type, 'status' => $req->status, 'duplicate' => false];
    }
}
