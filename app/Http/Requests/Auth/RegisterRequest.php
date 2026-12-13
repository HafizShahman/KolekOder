<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class RegisterRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'account_type' => ['nullable', 'in:customer,shop'],
        ];

        if ($this->isShop()) {
            $rules['shop_name'] = ['required', 'string', 'max:255'];
            $rules['initial'] = ['required', 'string', 'max:10', 'alpha_dash', 'unique:shops,initial'];
        }

        return $rules;
    }

    public function isShop(): bool
    {
        return $this->input('account_type', 'customer') === 'shop';
    }

    /** Keep the message the registration screen has always received. */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Validation error',
            'errors' => $validator->errors(),
        ], 422));
    }
}
