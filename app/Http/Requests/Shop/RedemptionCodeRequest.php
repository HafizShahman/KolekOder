<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;

/** Verify or apply a customer's redemption code at the counter. */
class RedemptionCodeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'code' => 'required|string|max:8',
            'order_id' => 'nullable|integer|exists:orders,id',
        ];
    }
}
