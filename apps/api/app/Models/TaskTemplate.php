<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskTemplate extends Model
{
    protected $fillable = [
        'event_type',
        'name',
        'version',
        'is_active',
        'meta',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'meta' => 'array',
        'version' => 'integer',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(TaskTemplateItem::class, 'template_id')->orderBy('sort');
    }
}
