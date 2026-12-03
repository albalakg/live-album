<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventTaskChecklistItem extends Model
{
    protected $fillable = [
        'task_id',
        'text',
        'is_done',
        'sort',
    ];

    protected $casts = [
        'is_done' => 'boolean',
        'sort' => 'integer',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(EventTask::class, 'task_id');
    }
}
