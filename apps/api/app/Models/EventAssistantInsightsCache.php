<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventAssistantInsightsCache extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'event_assistant_insights_cache';

    protected $primaryKey = 'event_id';

    protected $fillable = ['event_id', 'payload', 'data_hash', 'dismissed', 'computed_at'];

    protected $casts = [
        'payload' => 'array',
        'dismissed' => 'array',
        'computed_at' => 'datetime',
    ];
}
