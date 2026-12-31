<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A vendor the host saved to an event (from catalog or private), with deal status (saved → sent → quote → booked | declined). */
class EventVendor extends Model
{
    public const STATUS_SAVED = 'saved';
    public const STATUS_SENT = 'sent';
    public const STATUS_QUOTE = 'quote';
    public const STATUS_BOOKED = 'booked';
    public const STATUS_DECLINED = 'declined';

    protected $fillable = [
        'event_id',
        'vendor_id',
        'is_private',
        'custom_name',
        'custom_category_key',
        'custom_phone',
        'custom_city',
        'status',
        'package_id',
        'est_price',
        'agreed_price',
        'notes',
        'budget_expense_id',
        'booked_at',
    ];

    protected $casts = [
        'is_private' => 'boolean',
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

    public function tasks(): HasMany
    {
        return $this->hasMany(EventTask::class, 'event_vendor_id');
    }

    public function generatedTasks(): HasMany
    {
        return $this->hasMany(EventVendorGeneratedTask::class, 'event_vendor_id');
    }

    public function displayName(): string
    {
        if ($this->is_private) {
            return trim((string) $this->custom_name);
        }

        return trim((string) ($this->vendor?->name ?? $this->custom_name ?? ''));
    }

    public function categoryKey(): ?string
    {
        if ($this->is_private) {
            return $this->custom_category_key ?: null;
        }

        return $this->vendor?->category?->key ?: ($this->custom_category_key ?: null);
    }
}
