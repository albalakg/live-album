<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorReview extends Model
{
    protected $table = 'vendor_reviews';

    protected $fillable = ['event_id', 'vendor_id', 'user_id', 'rating', 'text', 'author_label', 'status'];

    protected $casts = ['rating' => 'integer'];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
