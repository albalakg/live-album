<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventBudgetGroupAvg extends Model
{
    protected $fillable = [
        'budget_id',
        'event_guest_group_id',
        'avg_per_couple',
    ];

    protected $casts = [
        'avg_per_couple' => 'integer',
    ];

    public function budget(): BelongsTo
    {
        return $this->belongsTo(EventBudget::class, 'budget_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(EventGuestGroup::class, 'event_guest_group_id');
    }
}
