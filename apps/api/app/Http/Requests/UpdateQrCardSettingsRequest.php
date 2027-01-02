<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateQrCardSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $hex = ['nullable', 'string', 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'];

        return [
            'design' => ['nullable', 'string', Rule::in(config('qr_card.designs', []))],
            'text'   => ['nullable', 'string', 'max:200'],
            'style'  => ['nullable', 'array'],
            'style.nameSize' => ['nullable', 'numeric', 'min:70', 'max:160'],
            'style.taglineSize' => ['nullable', 'numeric', 'min:70', 'max:160'],
            'style.textColor' => $hex,
            'style.taglineColor' => $hex,
            'style.textAlign' => ['nullable', 'string', Rule::in(['right', 'center', 'left'])],
            'style.textVAlign' => ['nullable', 'string', Rule::in(['start', 'center', 'end'])],
            'style.qrVPos' => ['nullable', 'string', Rule::in(['top', 'center', 'bottom'])],
            'style.qrHPos' => ['nullable', 'string', Rule::in(['right', 'center', 'left', 'start', 'end'])],
            'style.qrSize' => ['nullable', 'numeric', 'min:36', 'max:72'],
            'style.fontFamily' => ['nullable', 'string', Rule::in(['inherit', 'heebo', 'outfit', 'frank', 'amatic'])],
            'style.bold' => ['nullable', 'boolean'],
            'style.qrForeground' => $hex,
            'style.overlayColor' => ['nullable', 'string', 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'style.overlayOpacity' => ['nullable', 'numeric', 'min:0', 'max:70'],
            'style.cornerRadius' => ['nullable', 'numeric', 'min:0', 'max:48'],
            'style.padding' => ['nullable', 'numeric', 'min:8', 'max:24'],
        ];
    }
}
