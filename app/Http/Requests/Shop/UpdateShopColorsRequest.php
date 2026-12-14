<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;

class UpdateShopColorsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'primary_color' => 'required|string|max:7',
            'secondary_color' => 'nullable|string|max:7',
            'theme' => 'nullable|string|in:light,dark,system',
        ];
    }
}
