<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventTask extends Model
{
    public const STATUS_TODO = 'todo';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_DONE = 'done';

    public const SOURCE_TEMPLATE = 'template';
    public const SOURCE_AI = 'ai';
    public const SOURCE_MANUAL = 'manual';

    protected $fillable = [
        'event_id',
        'template_item_id',
        'title',
        'category',
        'status',
        'priority',
        'owner_user_id',
        'owner_label',
        'offset_value',
        'offset_unit',
        'offset_dir',
        'pinned_due_date',
        'due_date',
        'est_cost',
        'actual_cost',
        'vendor_category',
        'vendor_name',
        'notes',
        'reminder_days',
        'source',
        'ai_reason',
        'template_key',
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
        'est_cost' => 'integer',
        'actual_cost' => 'integer',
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
