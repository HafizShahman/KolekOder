<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReorderCategoriesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'category_ids' => 'required|array',
            'category_ids.*' => ['required', 'integer', Rule::exists('categories', 'id')->where('shop_id', $this->user()->shop?->id)],
        ];
    }
}
