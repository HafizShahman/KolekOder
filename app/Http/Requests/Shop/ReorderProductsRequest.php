<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReorderProductsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'product_ids' => 'required|array',
            'product_ids.*' => ['required', 'integer', Rule::exists('products', 'id')->where('shop_id', $this->user()->shop?->id)],
        ];
    }
}
