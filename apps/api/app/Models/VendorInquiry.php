<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorInquiry extends Model
{
    protected $table = 'vendor_inquiries';

    protected $fillable = ['event_id', 'vendor_id', 'user_id', 'package_id', 'message', 'snapshot', 'contact_shared', 'consent_at', 'channel', 'status', 'replied_at'];

    protected $casts = ['snapshot' => 'array', 'contact_shared' => 'boolean', 'consent_at' => 'datetime', 'replied_at' => 'datetime'];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
