<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BudgetTemplate extends Model
{
    protected $fillable = [
        'event_type',
        'mock_key',
        'name',
        'version',
        'is_active',
        'default_guests',
        'icon',
        'guest_note',
        'totals',
        'meta',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'default_guests' => 'integer',
        'version' => 'integer',
        'totals' => 'array',
        'meta' => 'array',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(BudgetTemplateItem::class, 'template_id')->orderBy('sort');
    }
}
