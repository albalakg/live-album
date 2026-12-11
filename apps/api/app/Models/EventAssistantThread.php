<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EventAssistantThread extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'event_id', 'user_id', 'title', 'title_source', 'page_origin', 'summary', 'summary_upto_message_id',
        'message_count', 'last_message_at',
    ];

    protected $casts = [
        'message_count' => 'integer',
        'last_message_at' => 'datetime',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(EventAssistantMessage::class, 'thread_id');
    }
}
