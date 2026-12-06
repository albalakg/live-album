<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorBlockedDate extends Model
{
    protected $table = 'vendor_blocked_dates';

    protected $fillable = ['vendor_id', 'date', 'reason'];

    protected $casts = ['date' => 'date'];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
