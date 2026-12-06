<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VendorCategory extends Model
{
    protected $fillable = ['key', 'name_he', 'icon', 'parent_id', 'price_unit', 'uses_capacity', 'color', 'sort', 'is_active'];

    protected $casts = [
        'uses_capacity' => 'boolean',
        'is_active' => 'boolean',
        'sort' => 'integer',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(VendorCategory::class, 'parent_id');
    }

    public function vendors(): HasMany
    {
        return $this->hasMany(Vendor::class, 'category_id');
    }

    public function toCatalogArray(): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name_he,
            'icon' => $this->icon,
            'price_unit' => $this->price_unit,
            'uses_capacity' => (bool) $this->uses_capacity,
            'color' => $this->color,
        ];
    }
}
