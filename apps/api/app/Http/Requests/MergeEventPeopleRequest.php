<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MergeEventPeopleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'source_id' => ['required', 'integer', 'min:1'],
            'target_id' => ['required', 'integer', 'min:1', 'different:source_id'],
        ];
    }
}
