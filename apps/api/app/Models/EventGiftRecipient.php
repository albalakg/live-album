<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventGiftRecipient extends Model
{
    protected $fillable = [
        'event_id',
        'provider',
        'provider_recipient_id',
        'kyc_status',
    ];

    public function event()
    {
        return $this->belongsTo(Event::class);
    }
}
