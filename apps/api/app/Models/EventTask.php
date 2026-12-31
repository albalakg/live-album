<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EventTask extends Model
{
    public const STATUS_TODO = 'todo';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_DONE = 'done';

    public const SOURCE_TEMPLATE = 'template';
    public const SOURCE_AI = 'ai';
    public const SOURCE_MANUAL = 'manual';

    public const KIND_TASK = 'task';
    public const KIND_MEETING = 'meeting';

    public const LINK_LINKED = 'linked';
    public const LINK_FREE = 'free';
    public const LINK_UNLINKED = 'unlinked';
    public const LINK_REMOVED = 'removed';

    protected $fillable = [
        'event_id',
        'template_item_id',
        'title',
        'category',
        'kind',
        'status',
        'priority',
        'owner_user_id',
        'owner_label',
        'offset_value',
        'offset_unit',
        'offset_dir',
        'pinned_due_date',
        'due_date',
        'due_time',
        'duration_minutes',
        'location',
        'est_cost',
        'actual_cost',
        'vendor_category',
        'vendor_name',
        'event_vendor_id',
        'vendor_link_state',
        'notes',
        'reminder_days',
        'source',
        'ai_reason',
        'template_key',
        'vendor_template_key',
        'completed_at',
        'last_reminded_on',
        'sort',
    ];

    protected $casts = [
        'pinned_due_date' => 'date',
        'due_date' => 'date',
        'last_reminded_on' => 'date',
        'completed_at' => 'datetime',
        'offset_value' => 'integer',
        'duration_minutes' => 'integer',
        'est_cost' => 'integer',
        'actual_cost' => 'integer',
        'event_vendor_id' => 'integer',
        'reminder_days' => 'integer',
        'sort' => 'integer',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function templateItem(): BelongsTo
    {
        return $this->belongsTo(TaskTemplateItem::class, 'template_item_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function eventVendor(): BelongsTo
    {
        return $this->belongsTo(EventVendor::class, 'event_vendor_id');
    }

    public function budgetPayment(): HasOne
    {
        return $this->hasOne(EventBudgetPayment::class, 'task_id');
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(EventTaskChecklistItem::class, 'task_id')->orderBy('sort');
    }

    public function dependsOn(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'event_task_dependencies',
            'task_id',
            'depends_on_task_id'
        );
    }

    public function isPinned(): bool
    {
        return $this->pinned_due_date !== null;
    }

    public function isLate(): bool
    {
        if ($this->status === self::STATUS_DONE || !$this->due_date) {
            return false;
        }

        return $this->due_date->lt(now()->startOfDay());
    }
}
