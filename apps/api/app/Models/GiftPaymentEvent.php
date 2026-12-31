<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GiftPaymentEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'gift_payment_id',
        'type',
        'payload',
        'created_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'created_at' => 'datetime',
    ];

    public function payment()
    {
        return $this->belongsTo(GiftPayment::class, 'gift_payment_id');
    }
}
