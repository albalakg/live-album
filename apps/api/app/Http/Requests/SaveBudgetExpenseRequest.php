<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveBudgetExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category_id' => 'nullable|integer',
            'title' => 'sometimes|string|max:255',
            'vendor_name' => 'nullable|string|max:160',
            'vendor_ref' => 'nullable|string|max:64',
            'mode' => 'nullable|in:fixed,per_head,head',
            'unit_price' => 'nullable|integer|min:0',
            'qty' => 'nullable|integer|min:0',
            'planned' => 'nullable|integer|min:0',
            'quote' => 'nullable|integer|min:0',
            'agreed' => 'nullable|integer|min:0',
            'status' => 'nullable|in:idea,quoted,booked,paid',
            'note' => 'nullable|string',
            'reserve' => 'nullable|boolean',
            'scale' => 'nullable|boolean',
            'sort' => 'nullable|integer|min:0',
        ];
    }
}
