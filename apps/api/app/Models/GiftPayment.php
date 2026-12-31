<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GiftPayment extends Model
{
    protected $fillable = [
        'public_id',
        'event_id',
        'guest_id',
        'payer_name',
        'payer_contact',
        'blessing',
        'gift_amount',
        'fee_amount',
        'total_amount',
        'currency',
        'provider',
        'provider_page_id',
        'provider_transaction_id',
        'status',
        'thanks_sent',
        'flagged',
        'flag_reason',
        'paid_at',
        'refunded_at',
        'chargeback_at',
    ];

    protected $casts = [
        'gift_amount' => 'integer',
        'fee_amount' => 'integer',
        'total_amount' => 'integer',
        'thanks_sent' => 'boolean',
        'flagged' => 'boolean',
        'paid_at' => 'datetime',
        'refunded_at' => 'datetime',
        'chargeback_at' => 'datetime',
    ];

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function events()
    {
        return $this->hasMany(GiftPaymentEvent::class);
    }
}
