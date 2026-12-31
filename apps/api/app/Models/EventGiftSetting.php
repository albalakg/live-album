<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventGiftSetting extends Model
{
    protected $fillable = [
        'event_id',
        'mode',
        'suggested_amounts',
        'min_amount',
        'max_amount',
        'fee_percent',
        'fee_payer',
        'external_link',
    ];

    protected $casts = [
        'suggested_amounts' => 'array',
        'min_amount' => 'integer',
        'max_amount' => 'integer',
        'fee_percent' => 'float',
    ];

    public function event()
    {
        return $this->belongsTo(Event::class);
    }
}
