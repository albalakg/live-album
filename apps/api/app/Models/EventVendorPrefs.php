<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What the host told us about the event for vendor matching (city, guests, budget, styles). */
class EventVendorPrefs extends Model
{
    protected $table = 'event_vendor_prefs';

    protected $fillable = ['event_id', 'city', 'region', 'guests', 'budget', 'styles', 'shares'];

    protected $casts = [
        'guests' => 'integer',
        'budget' => 'integer',
        'styles' => 'array',
        'shares' => 'array',
    ];
}
