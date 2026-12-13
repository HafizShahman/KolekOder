<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required'],
            // false: the token lasts 12 hours instead of until sign-out.
            'remember' => ['sometimes', 'boolean'],
        ];
    }
}
