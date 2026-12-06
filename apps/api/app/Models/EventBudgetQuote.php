<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventBudgetQuote extends Model
{
    protected $fillable = [
        'expense_id',
        'vendor_name',
        'amount',
        'includes',
        'picked',
        'sort',
    ];

    protected $casts = [
        'amount' => 'integer',
        'picked' => 'boolean',
        'sort' => 'integer',
    ];

    public function expense(): BelongsTo
    {
        return $this->belongsTo(EventBudgetExpense::class, 'expense_id');
    }
}
