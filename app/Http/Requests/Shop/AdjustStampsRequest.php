<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;

class AdjustStampsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'amount' => 'required|integer|between:-1000,1000|not_in:0',
            'reason' => 'required|string|max:255',
        ];
    }

    public function messages(): array
    {
        return ['amount.not_in' => 'Enter how many stamps to add or remove.'];
    }
}
