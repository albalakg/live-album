<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventAssistantAction extends Model
{
    use HasUlids;

    public const STATE_PENDING = 'pending';
    public const STATE_DONE = 'done';
    public const STATE_REJECTED = 'rejected';
    public const STATE_FAILED = 'failed';

    protected $fillable = ['message_id', 'event_id', 'user_id', 'kind', 'arguments', 'state', 'result', 'confirmed_at'];

    protected $casts = [
        'arguments' => 'array',
        'result' => 'array',
        'confirmed_at' => 'datetime',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(EventAssistantMessage::class, 'message_id');
    }
}
