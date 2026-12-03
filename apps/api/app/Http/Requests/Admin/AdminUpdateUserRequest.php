<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminUpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = (int) $this->route('id');

        return [
            'first_name' => 'sometimes|required|string|max:100',
            'last_name' => 'sometimes|nullable|string|max:100',
            'email' => ['sometimes', 'required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($id)],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if (!$this->hasAny(['first_name', 'last_name', 'email'])) {
                $v->errors()->add('first_name', 'Send at least one of first_name, last_name, email.');
            }
        });
    }

    /** @return array{first_name?: string, last_name?: string, email?: string} */
    public function payload(): array
    {
        $data = $this->validated();
        if (array_key_exists('last_name', $data)) {
            $data['last_name'] = (string) ($data['last_name'] ?? '');
        }
        if (array_key_exists('email', $data)) {
            $data['email'] = mb_strtolower(trim($data['email']));
        }

        return $data;
    }
}
