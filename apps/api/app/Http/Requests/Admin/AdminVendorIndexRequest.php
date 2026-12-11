<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AdminVendorIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => 'nullable|string|max:120',
            'status' => 'nullable|in:' . implode(',', (array) config('vendors.vendor_statuses')),
            'category' => 'nullable|string|max:32',
            'listing_source' => 'nullable|in:self_registered,public_index',
            'demo' => 'nullable|in:0,1',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ];
    }
}
