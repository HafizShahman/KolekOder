<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class StoreRedemptionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'shop_id' => 'required|integer|exists:shops,id',
        ];
    }
}
