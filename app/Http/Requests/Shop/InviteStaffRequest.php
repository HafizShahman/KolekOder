<?php

namespace App\Http\Requests\Shop;

use App\Domain\Staff\ShopRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteStaffRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|email:rfc|max:255',
            'role' => ['required', Rule::in(array_map(fn (ShopRole $r) => $r->value, ShopRole::assignable()))],
        ];
    }
}
