<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetTemplateItem extends Model
{
    protected $fillable = [
        'template_id',
        'key',
        'title',
        'basis',
        'low',
        'mid',
        'high',
        'sources',
        'category',
        'notes',
        'sort',
    ];

    protected $casts = [
        'low' => 'integer',
        'mid' => 'integer',
        'high' => 'integer',
        'sources' => 'array',
        'sort' => 'integer',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(BudgetTemplate::class, 'template_id');
    }
}
