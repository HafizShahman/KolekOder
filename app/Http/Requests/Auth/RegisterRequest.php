<?php

namespace App\Http\Requests\Auth;

use App\Models\Shop;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            // The sign-up screens show the password instead of asking for it twice;
            // a password_confirmation that is sent must still match.
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'password_confirmation' => ['sometimes', 'same:password'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 \-]{6,20}$/'],
            'account_type' => ['nullable', 'in:customer,shop'],
        ];

        if ($this->isShop()) {
            $rules['shop_name'] = ['required', 'string', 'max:255'];
            $rules['initial'] = ['required', 'string', 'max:10', 'alpha_dash', 'unique:shops,initial'];
            $rules['business_type'] = ['nullable', Rule::in(Shop::BUSINESS_TYPES)];
            $rules['plan'] = ['nullable', 'string', Rule::exists('plans', 'slug')->where('is_active', true)];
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
