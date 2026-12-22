<?php

namespace App\Http\Requests;

use App\Rules\PasswordRule;
use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'token'     => 'required|string|size:50',
            'password'  => ['required', new PasswordRule],
            // Optional for older API clients, but must match when sent (the web form always sends it).
            'password_confirmation' => 'sometimes|same:password',
        ];
    }
}
