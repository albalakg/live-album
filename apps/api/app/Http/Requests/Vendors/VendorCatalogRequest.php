<?php

namespace App\Http\Requests\Vendors;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VendorCatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('tiers'))) {
            $this->merge(['tiers' => array_filter(explode(',', $this->input('tiers')))]);
        }
        if ($this->has('hide_busy')) {
            $this->merge(['hide_busy' => filter_var($this->input('hide_busy'), FILTER_VALIDATE_BOOLEAN)]);
        }
    }

    public function rules(): array
    {
        return [
            'category' => 'nullable|string|max:32',
            'region' => ['nullable', 'string', Rule::in(array_merge(['all'], array_keys((array) config('vendors.regions'))))],
            'q' => 'nullable|string|max:100',
            'min_rating' => 'nullable|numeric|min:0|max:5',
            'max_price' => 'nullable|integer|min:0|max:10000000',
            'tiers' => 'nullable|array',
            'tiers.*' => 'integer|in:1,2,3',
            'style' => ['nullable', 'string', Rule::in(array_keys((array) config('vendors.styles')))],
            'event_type' => ['nullable', 'string', Rule::in(array_keys((array) config('vendors.event_types')))],
            'guests' => 'nullable|integer|min:1|max:5000',
            'hide_busy' => 'nullable|boolean',
            'sort' => 'nullable|in:match,rating,price_asc,price_desc',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:6|max:60',
        ];
    }
}
