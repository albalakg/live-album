<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventVendorGeneratedTask extends Model
{
    protected $fillable = [
        'event_vendor_id',
        'template_key',
        'task_id',
    ];

    public function eventVendor(): BelongsTo
    {
        return $this->belongsTo(EventVendor::class, 'event_vendor_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(EventTask::class, 'task_id');
    }
}
