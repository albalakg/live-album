<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventBudgetPayment extends Model
{
    protected $fillable = [
        'expense_id',
        'label',
        'amount',
        'due_date',
        'paid_at',
        'method',
        'task_id',
        'sort',
    ];

    protected $casts = [
        'amount' => 'integer',
        'due_date' => 'date',
        'paid_at' => 'date',
        'sort' => 'integer',
    ];

    public function expense(): BelongsTo
    {
        return $this->belongsTo(EventBudgetExpense::class, 'expense_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(EventTask::class, 'task_id');
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }
}
