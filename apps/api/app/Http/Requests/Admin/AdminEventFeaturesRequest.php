<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AdminEventFeaturesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'seating_addon' => 'required_without:messaging_pro|boolean',
            'messaging_pro' => 'required_without:seating_addon|boolean',
        ];
    }
}
