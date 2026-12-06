<?php

namespace App\Http\Requests\Vendors;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateVendorPrefsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'city' => 'nullable|string|max:80',
            'region' => ['nullable', 'string', Rule::in(array_keys((array) config('vendors.regions')))],
            'guests' => 'nullable|integer|min:1|max:5000',
            'budget' => 'nullable|integer|min:0|max:100000000',
            'styles' => 'nullable|array|max:3',
            'styles.*' => ['string', Rule::in(array_keys((array) config('vendors.styles')))],
            'shares' => 'nullable|array',
            'shares.*' => 'numeric|min:0|max:1',
        ];
    }
}
