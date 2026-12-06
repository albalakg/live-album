<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventBudgetCategory extends Model
{
    protected $fillable = [
        'budget_id',
        'name',
        'color',
        'sort',
    ];

    protected $casts = [
        'sort' => 'integer',
    ];

    public function budget(): BelongsTo
    {
        return $this->belongsTo(EventBudget::class, 'budget_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(EventBudgetExpense::class, 'category_id');
    }
}
