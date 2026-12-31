<?php

namespace App\Http\Requests;

use App\Services\Tasks\TaskAiService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveEventTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => 'sometimes|required|string|max:255',
            'category' => ['nullable', 'string', Rule::in(TaskAiService::CATEGORIES)],
            'kind' => 'nullable|string|in:task,meeting',
            'status' => 'nullable|string|in:todo,in_progress,done',
            'priority' => 'nullable|string|in:high,medium,low',
            'owner_user_id' => 'nullable|integer|exists:users,id',
            'owner_label' => 'nullable|string|max:120',
            'offset_value' => 'nullable|integer|min:0|max:999',
            'offset_unit' => 'nullable|string|in:day,week,month',
            'offset_dir' => 'nullable|string|in:before,on,after',
            'pinned_due_date' => 'nullable|date',
            'due_time' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'duration_minutes' => 'nullable|integer|min:5|max:1440',
            'location' => 'nullable|string|max:255',
            'est_cost' => 'nullable|integer|min:0',
            'actual_cost' => 'nullable|integer|min:0',
            'vendor_category' => 'nullable|string|max:32',
            'vendor_name' => 'nullable|string|max:160',
            'event_vendor_id' => 'nullable|integer|min:1',
            'vendor_link_state' => 'nullable|string|in:linked,free,unlinked,removed',
            'vendor_template_key' => 'nullable|string|max:64',
            'notes' => 'nullable|string|max:5000',
            'reminder_days' => 'nullable|integer|min:0|max:90',
            'sort' => 'nullable|integer|min:0',
            'checklist' => 'nullable|array',
            'checklist.*.text' => 'nullable|string|max:255',
            'checklist.*.is_done' => 'nullable|boolean',
            'depends_on_task_ids' => 'nullable|array',
            'depends_on_task_ids.*' => 'integer',
            'source' => 'nullable|string|in:template,ai,manual',
            'ai_reason' => 'nullable|string|max:500',
            'expected_updated_at' => 'nullable|string|max:64',
        ];
    }
}
