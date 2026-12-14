<?php

namespace App\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;

class StorePublicOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'shop_id' => 'required|exists:shops,id',
            'items' => 'required|array|min:1|max:50',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:99',
            'items.*.variant' => 'nullable|string',
            'items.*.addons' => 'nullable|array',
            'items.*.note' => 'nullable|string|max:200',
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'nullable|string|max:30',
            'fulfilment' => 'nullable|in:dine_in,takeaway',
            'table_token' => 'nullable|string|max:32',
            'pickup_at' => 'nullable|date',
            'voucher_code' => 'nullable|string|max:40',
            'payment' => 'nullable|in:counter,fpx,duitnow_qr',
            'customer_email' => 'nullable|email|max:255',
        ];
    }
}
