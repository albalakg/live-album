<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorArea extends Model
{
    protected $table = 'vendor_areas';

    protected $fillable = ['vendor_id', 'region', 'city'];

    protected $casts = [];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
