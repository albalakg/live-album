<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vendor;

/**
 * Vendor profiles. Admins manage everything (through /api/admin). A vendor owner may only see their own request
 * and edit it while it waits for approval; once active, changes go through the SnapShare team (closed catalog).
 */
class VendorPolicy
{
    public function view(User $user, Vendor $vendor): bool
    {
        return $user->isAdmin() || (int) $vendor->owner_user_id === (int) $user->id;
    }

    public function update(User $user, Vendor $vendor): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return (int) $vendor->owner_user_id === (int) $user->id
            && in_array($vendor->status, [Vendor::STATUS_DRAFT, Vendor::STATUS_PENDING], true);
    }

    public function approve(User $user, Vendor $vendor): bool
    {
        return $user->isAdmin();
    }
}
