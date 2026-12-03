<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskTemplateItem extends Model
{
    protected $fillable = [
        'template_id',
        'key',
        'title',
        'category',
        'offset_value',
        'offset_unit',
        'offset_dir',
        'priority',
        'default_owner_slot',
        'vendor_category',
        'est_cost',
        'checklist',
        'depends_on_keys',
        'applies_if',
        'notes',
        'sort',
    ];

    protected $casts = [
        'checklist' => 'array',
        'depends_on_keys' => 'array',
        'applies_if' => 'array',
        'offset_value' => 'integer',
        'est_cost' => 'integer',
        'sort' => 'integer',
        'default_owner_slot' => 'integer',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(TaskTemplate::class, 'template_id');
    }
}
