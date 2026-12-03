<?php

namespace App\Http\Requests\Admin;

use App\Services\Admin\AdminPresenter;
use Illuminate\Foundation\Http\FormRequest;

class AdminEventIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => 'nullable|string|max:120',
            'status' => 'nullable|in:' . implode(',', AdminPresenter::EVENT_STATUS),
            'plan' => 'nullable|integer|exists:subscriptions,id',
            'event_type' => 'nullable|string|max:32',
            'user_id' => 'nullable|integer|min:1',
            'starts_from' => 'nullable|date_format:Y-m-d',
            'starts_to' => 'nullable|date_format:Y-m-d|after_or_equal:starts_from',
            'sort' => 'nullable|in:newest,oldest,starts_at,name',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ];
    }
}
