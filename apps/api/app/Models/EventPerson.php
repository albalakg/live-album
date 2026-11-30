<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventPerson extends Model
{
    protected $table = 'event_people';

    protected $fillable = [
        'event_id',
        'rekognition_user_id',
        'display_name',
        'is_hidden',
        'cover_face_id',
        'best_quality_score',
        'photo_count',
    ];

    protected $casts = [
        'is_hidden' => 'boolean',
        'photo_count' => 'integer',
        'best_quality_score' => 'integer',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function faces(): HasMany
    {
        return $this->hasMany(EventFace::class, 'event_person_id');
    }

    public function assets(): BelongsToMany
    {
        return $this->belongsToMany(
            EventAsset::class,
            'event_person_assets',
            'event_person_id',
            'event_asset_id'
        )->withTimestamps();
    }

    public function coverFace(): BelongsTo
    {
        return $this->belongsTo(EventFace::class, 'cover_face_id');
    }

    public function displayLabel(): string
    {
        if ($this->display_name) {
            return $this->display_name;
        }

        return 'אורח ' . $this->id;
    }
}
