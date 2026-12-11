<?php

namespace App\Http\Requests\Vendors;

use App\Models\VendorClaimRequest;
use Illuminate\Foundation\Http\FormRequest;

/** Public form: an owner (signed in or not) asks to claim or remove an index listing. */
class VendorClaimRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => 'required|in:' . VendorClaimRequest::TYPE_CLAIM . ',' . VendorClaimRequest::TYPE_REMOVAL,
            'contact_name' => 'required|string|min:2|max:120',
            'contact_email' => 'required|email:rfc|max:190',
            'contact_phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{7,32}$/'],
            // A link or an @handle that proves the sender runs the business.
            'proof_url' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
        ];
    }

    public function messages(): array
    {
        return [
            'type.in' => 'סוג הבקשה לא תקין.',
            'contact_name.required' => 'נא למלא שם מלא.',
            'contact_email.required' => 'נא למלא כתובת אימייל.',
            'contact_email.email' => 'כתובת האימייל לא תקינה.',
            'contact_phone.regex' => 'מספר הטלפון לא תקין.',
        ];
    }
}
