<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorMedia extends Model
{
    protected $table = 'vendor_media';

    protected $fillable = ['vendor_id', 'path', 'kind', 'caption', 'position'];

    protected $casts = ['position' => 'integer'];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
