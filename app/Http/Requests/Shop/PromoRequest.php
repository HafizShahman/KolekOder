<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PromoRequest extends FormRequest
{
    public function rules(): array
    {
        $type = $this->input('type', $this->route('promo')?->type);
        $required = $this->isMethod('post') ? 'required' : 'sometimes';
        $promoId = $this->route('promo')?->id;

        return [
            'name' => "$required|string|max:80",
            'type' => [$required, Rule::in(['multiplier', 'bonus', 'birthday', 'first_order', 'voucher'])],
            'description' => 'nullable|string|max:255',
            'multiplier' => [Rule::requiredIf($type === 'multiplier' && $this->isMethod('post')), 'nullable', 'numeric', 'min:1.1', 'max:5'],
            'bonus_stamps' => [Rule::requiredIf(in_array($type, ['bonus', 'birthday', 'first_order'], true) && $this->isMethod('post')), 'nullable', 'integer', 'min:1', 'max:100'],
            'weekdays' => 'nullable|array',
            'weekdays.*' => 'integer|between:1,7',
            'code' => [
                Rule::requiredIf($type === 'voucher' && $this->isMethod('post')), 'nullable', 'string', 'max:40', 'alpha_dash',
                Rule::unique('promos', 'code')->where('shop_id', $this->user()->shop?->id)->ignore($promoId),
            ],
            'discount_type' => [Rule::requiredIf($type === 'voucher' && $this->isMethod('post')), 'nullable', 'in:fixed,percent'],
            'discount_value' => [Rule::requiredIf($type === 'voucher' && $this->isMethod('post')), 'nullable', 'numeric', 'min:0.01', $this->input('discount_type') === 'percent' ? 'max:100' : 'max:9999'],
            'min_spend' => 'nullable|numeric|min:0',
            'max_uses' => 'nullable|integer|min:1',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'is_active' => 'sometimes|boolean',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('code')) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }
}
