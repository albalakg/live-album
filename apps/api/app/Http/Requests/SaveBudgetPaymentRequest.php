<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveBudgetPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'label' => 'sometimes|string|max:160',
            'amount' => 'sometimes|integer|min:0',
            'due_date' => 'nullable|date',
            'paid_at' => 'nullable|date',
            'method' => 'nullable|string|max:32',
            'sort' => 'nullable|integer|min:0',
        ];
    }
}
