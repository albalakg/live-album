<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventFaceCollection extends Model
{
    public const STATUS_INDEXING = 'indexing';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'event_id',
        'rekognition_collection_id',
        'status',
        'indexed_assets',
        'face_count',
        'last_error',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
