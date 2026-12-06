<?php

namespace App\Http\Requests\Vendors;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Vendor profile fields, shared by the admin form and the "join as a vendor" request. */
class SaveVendorProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function creating(): bool
    {
        return $this->isMethod('post');
    }

    public function rules(): array
    {
        $req = $this->creating() ? 'required' : 'sometimes';
        $regions = array_keys((array) config('vendors.regions'));

        return [
            'name' => "$req|string|min:2|max:160",
            'category' => [$req, 'string', Rule::exists('vendor_categories', 'key')],
            'tagline' => 'nullable|string|max:200',
            'bio' => 'nullable|string|max:4000',
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{7,32}$/'],
            'whatsapp' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{7,32}$/'],
            'email' => 'nullable|email|max:190',
            'website' => 'nullable|url|max:255',
            'instagram' => 'nullable|string|max:120',
            'city' => "$req|string|max:80",
            'region' => ['nullable', 'string', Rule::in($regions)],
            'lat' => 'nullable|numeric|between:29,34',
            'lng' => 'nullable|numeric|between:34,36',
            'price_from' => 'nullable|integer|min:0|max:10000000',
            'price_on_request' => 'nullable|boolean',
            'price_unit' => 'nullable|in:event,head',
            'capacity_min' => 'nullable|integer|min:0|max:10000',
            'capacity_max' => 'nullable|integer|min:0|max:10000|gte:capacity_min',
            'years_active' => 'nullable|integer|min:0|max:80',
            'response_hours' => 'nullable|integer|min:0|max:240',
            'areas' => 'nullable|array|max:6',
            'areas.*' => ['string', Rule::in($regions)],
            'styles' => 'nullable|array|max:6',
            'styles.*' => ['string', Rule::in(array_keys((array) config('vendors.styles')))],
            'event_types' => 'nullable|array|max:6',
            'event_types.*' => ['string', Rule::in(array_keys((array) config('vendors.event_types')))],
            'packages' => 'nullable|array|max:6',
            'packages.*.id' => 'nullable|integer|min:1',
            'packages.*.name' => 'required_with:packages|string|max:120',
            'packages.*.price' => 'nullable|integer|min:0|max:10000000',
            'packages.*.price_on_request' => 'nullable|boolean',
            'packages.*.unit' => 'nullable|in:event,head',
            'packages.*.features' => 'nullable|array|max:3',
            'packages.*.features.*' => 'string|max:120',
            'blocked_dates' => 'nullable|array|max:400',
            'blocked_dates.*' => 'date_format:Y-m-d',
        ];
    }
}
