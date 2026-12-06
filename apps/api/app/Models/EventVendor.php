<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A vendor the host saved to an event, with the deal status (saved → sent → quote → booked | declined). */
class EventVendor extends Model
{
    public const STATUS_SAVED = 'saved';
    public const STATUS_SENT = 'sent';
    public const STATUS_QUOTE = 'quote';
    public const STATUS_BOOKED = 'booked';
    public const STATUS_DECLINED = 'declined';

    protected $fillable = [
        'event_id', 'vendor_id', 'status', 'package_id', 'est_price', 'agreed_price', 'notes', 'budget_expense_id', 'booked_at',
    ];

    protected $casts = [
        'est_price' => 'integer',
        'agreed_price' => 'integer',
        'booked_at' => 'datetime',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(VendorPackage::class, 'package_id');
    }

    public function budgetExpense(): BelongsTo
    {
        return $this->belongsTo(EventBudgetExpense::class, 'budget_expense_id');
    }
}
