<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'image' => 'nullable|image|max:1024',
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('shop_id', $this->user()->shop?->id)],
            'variants' => 'nullable|array',
            'variants.*.name' => 'required|string|max:50',
            'variants.*.price_modifier' => 'nullable|numeric',
            'variants.*.is_default' => 'nullable|boolean',
            'addons' => 'nullable|array',
            'addons.*.name' => 'required|string|max:100',
            'addons.*.price' => 'nullable|numeric|min:0',
        ];
    }
}
