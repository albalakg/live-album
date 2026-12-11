<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A business owner asking to take over (claim) or remove an unverified index listing. Never triggers an automatic email. */
class VendorClaimRequest extends Model
{
    public const TYPE_CLAIM = 'claim';
    public const TYPE_REMOVAL = 'removal';

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'vendor_id', 'type', 'contact_name', 'contact_email', 'contact_phone', 'proof_url', 'notes', 'status',
        'submitted_by_user_id', 'ip_address', 'reviewed_at', 'reviewed_by',
    ];

    protected $casts = ['reviewed_at' => 'datetime'];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withTrashed();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
