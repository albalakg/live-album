<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventAssistantMessage extends Model
{
    public const UPDATED_AT = null;

    public const ROLE_USER = 'user';
    public const ROLE_ASSISTANT = 'assistant';

    protected $fillable = ['thread_id', 'role', 'content', 'blocks', 'page', 'ai_usage_log_id', 'client_msg_id'];

    protected $casts = [
        'blocks' => 'array',
    ];

    public function thread(): BelongsTo
    {
        return $this->belongsTo(EventAssistantThread::class, 'thread_id');
    }
}
