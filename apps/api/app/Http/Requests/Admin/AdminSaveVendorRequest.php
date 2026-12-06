<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Vendors\SaveVendorProfileRequest;

class AdminSaveVendorRequest extends SaveVendorProfileRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'status' => 'nullable|in:' . implode(',', (array) config('vendors.vendor_statuses')),
            'verified' => 'nullable|boolean',
        ];
    }
}
