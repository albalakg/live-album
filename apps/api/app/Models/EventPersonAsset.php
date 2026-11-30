<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventPersonAsset extends Model
{
    protected $fillable = [
        'event_person_id',
        'event_asset_id',
    ];

    public function person(): BelongsTo
    {
        return $this->belongsTo(EventPerson::class, 'event_person_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(EventAsset::class, 'event_asset_id');
    }
}
