<?php

namespace App\Http\Requests\Admin;

use App\Services\Admin\AdminEventService;
use Illuminate\Foundation\Http\FormRequest;

class AdminUnarchiveEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['status' => 'nullable|in:' . implode(',', array_keys(AdminEventService::RESTORABLE))];
    }
}
