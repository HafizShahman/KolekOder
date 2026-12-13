<?php

namespace App\Http\Requests\Shop;

use App\Domain\Staff\ShopRole;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateStaffRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('member'));
    }

    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in(array_map(fn (ShopRole $r) => $r->value, ShopRole::assignable()))],
        ];
    }
}
