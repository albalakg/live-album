<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventBudget extends Model
{
    protected $fillable = [
        'event_id',
        'total',
        'currency',
        'template_key',
        'reserve_pct',
        'guaranteed',
        'min_billed',
        'forecast',
    ];

    protected $casts = [
        'total' => 'integer',
        'reserve_pct' => 'integer',
        'guaranteed' => 'integer',
        'min_billed' => 'integer',
        'forecast' => 'array',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(EventBudgetCategory::class, 'budget_id')->orderBy('sort');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(EventBudgetExpense::class, 'budget_id')->orderBy('sort');
    }

    public function gifts(): HasMany
    {
        return $this->hasMany(EventBudgetGift::class, 'budget_id');
    }

    public function groupAvgs(): HasMany
    {
        return $this->hasMany(EventBudgetGroupAvg::class, 'budget_id');
    }
}
