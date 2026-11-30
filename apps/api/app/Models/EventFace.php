<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventFace extends Model
{
    protected $fillable = [
        'event_id',
        'event_asset_id',
        'rekognition_face_id',
        'event_person_id',
        'confidence',
        'bounding_box',
        'quality_score',
        'quality',
        'clustered',
    ];

    protected $casts = [
        'bounding_box' => 'array',
        'quality' => 'array',
        'quality_score' => 'integer',
        'clustered' => 'boolean',
        'confidence' => 'float',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(EventAsset::class, 'event_asset_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(EventPerson::class, 'event_person_id');
    }
}
