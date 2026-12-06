<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventBudgetExpense extends Model
{
    public const STATUS_IDEA = 'idea';
    public const STATUS_QUOTED = 'quoted';
    public const STATUS_BOOKED = 'booked';
    public const STATUS_PAID = 'paid';

    public const MODE_FIXED = 'fixed';
    public const MODE_PER_HEAD = 'per_head';

    protected $fillable = [
        'budget_id',
        'category_id',
        'title',
        'vendor_name',
        'vendor_ref',
        'mode',
        'unit_price',
        'qty',
        'planned',
        'quote',
        'agreed',
        'status',
        'note',
        'reserve',
        'scale',
        'sort',
    ];

    protected $casts = [
        'unit_price' => 'integer',
        'qty' => 'integer',
        'planned' => 'integer',
        'quote' => 'integer',
        'agreed' => 'integer',
        'reserve' => 'boolean',
        'scale' => 'boolean',
        'sort' => 'integer',
    ];

    public function budget(): BelongsTo
    {
        return $this->belongsTo(EventBudget::class, 'budget_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(EventBudgetCategory::class, 'category_id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(EventBudgetQuote::class, 'expense_id')->orderBy('sort');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(EventBudgetPayment::class, 'expense_id')->orderBy('sort')->orderBy('id');
    }

    public function expectedAmount(): int
    {
        return (int) ($this->agreed ?? $this->quote ?? $this->planned ?? 0);
    }

    public function paidAmount(): int
    {
        return (int) $this->payments->filter(fn (EventBudgetPayment $p) => $p->paid_at !== null)->sum('amount');
    }
}
