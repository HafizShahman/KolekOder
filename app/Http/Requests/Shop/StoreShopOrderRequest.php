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
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.variant' => 'nullable|string',
            'items.*.addons' => 'nullable|array',
            'items.*.note' => 'nullable|string|max:200',
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('shop_id', $shopId)],
            'notes' => 'nullable|string|max:500',
        ];
    }
}
