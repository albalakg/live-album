<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SeatingLayoutImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image' => 'required|file|mimes:jpg,jpeg,png,webp|max:' . (int) config('seating.layout_import.max_upload_kb', 8192),
            'hint'  => 'sometimes|nullable|string|max:300',
        ];
    }
}
