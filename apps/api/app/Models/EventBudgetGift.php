<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventBudgetGift extends Model
{
    protected $fillable = [
        'budget_id',
        'event_guest_id',
        'kind',
        'status',
        'amount',
        'date',
        'note',
    ];

    protected $casts = [
        'amount' => 'integer',
        'date' => 'date',
    ];

    public function budget(): BelongsTo
    {
        return $this->belongsTo(EventBudget::class, 'budget_id');
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(EventGuest::class, 'event_guest_id');
    }
}
