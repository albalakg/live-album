<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorPackage extends Model
{
    protected $table = 'vendor_packages';

    protected $fillable = ['vendor_id', 'name', 'price', 'price_on_request', 'unit', 'features', 'sort'];

    protected $casts = ['price' => 'integer', 'price_on_request' => 'boolean', 'features' => 'array', 'sort' => 'integer'];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
