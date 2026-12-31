<?php

namespace App\Http\Requests\Vendors;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Save to my event (POST, needs vendor_id) or update a saved/private vendor (PATCH). */
class SaveEventVendorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'vendor_id' => [$creating ? 'required' : 'prohibited', 'integer', 'min:1'],
            'status' => ['nullable', 'string', Rule::in((array) config('vendors.event_vendor_statuses'))],
            'package_id' => 'nullable|integer|min:1',
            'est_price' => 'nullable|integer|min:0|max:100000000',
            'agreed_price' => 'nullable|integer|min:0|max:100000000',
            'notes' => 'nullable|string|max:2000',
            'custom_name' => 'nullable|string|max:160',
            'custom_category_key' => 'nullable|string|max:32',
            'custom_phone' => 'nullable|string|max:40',
            'custom_city' => 'nullable|string|max:80',
        ];
    }
}
