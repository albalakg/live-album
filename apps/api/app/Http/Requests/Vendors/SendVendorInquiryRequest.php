<?php

namespace App\Http\Requests\Vendors;

use Illuminate\Foundation\Http\FormRequest;

class SendVendorInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'message' => 'required|string|min:2|max:2000',
            'consent' => 'accepted',
            'share_contact' => 'nullable|boolean',
            'contact_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'package_id' => 'nullable|integer|min:1',
            'channel' => 'nullable|in:whatsapp,email',
        ];
    }

    public function messages(): array
    {
        return ['consent.accepted' => 'יש לאשר שליחה של פרטי האירוע לספק.'];
    }
}
