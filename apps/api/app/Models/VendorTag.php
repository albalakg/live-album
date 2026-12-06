<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorTag extends Model
{
    protected $table = 'vendor_tags';

    protected $fillable = ['vendor_id', 'kind', 'value'];

    protected $casts = [];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
