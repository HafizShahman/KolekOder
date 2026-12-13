<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreTenantRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'shop_name' => 'required|string|max:255',
            'initial' => 'required|string|max:10|alpha_dash|unique:shops,initial',
        ];
    }
}
