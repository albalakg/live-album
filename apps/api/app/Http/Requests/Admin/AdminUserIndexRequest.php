<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AdminUserIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the `admin` middleware already ran
    }

    public function rules(): array
    {
        return [
            'q' => 'nullable|string|max:120',
            'status' => 'nullable|in:active,pending,disabled',
            'role' => 'nullable|in:admin,user',
            'plan' => 'nullable|integer|exists:subscriptions,id',
            'sort' => 'nullable|in:newest,oldest,name,email',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ];
    }
}
