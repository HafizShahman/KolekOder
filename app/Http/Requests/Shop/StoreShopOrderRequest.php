<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShopOrderRequest extends FormRequest
{
    public function rules(): array
    {
        $shopId = $this->user()->shop?->id;

        return [
            'items' => 'required|array|min:1',
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('shop_id', $shopId)],
            'items.*.quantity' => 'required|integer|min:1|max:999',
            'items.*.variant' => 'nullable|string',
            'items.*.addons' => 'nullable|array',
            'items.*.note' => 'nullable|string|max:200',
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('shop_id', $shopId)],
            'notes' => 'nullable|string|max:500',
            'fulfilment' => 'nullable|in:dine_in,takeaway',
            'table_id' => ['nullable', 'integer', Rule::exists('shop_tables', 'id')->where('shop_id', $shopId)],
            'pickup_at' => 'nullable|date',
            'payment_method' => 'nullable|in:cash,card,duitnow_qr',
            'voucher_code' => 'nullable|string|max:40',
        ];
    }
}
