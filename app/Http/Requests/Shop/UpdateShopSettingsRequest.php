<?php

namespace App\Http\Requests\Shop;

use App\Models\Shop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateShopSettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'shop_name' => 'required|string|max:255',
            'initial' => 'nullable|string|max:10|alpha_dash',
            'shop_address' => 'nullable|string|max:500',
            'shop_logo' => 'nullable|image|max:512',
            'day_start_time' => ['nullable', 'string', 'regex:/^([01][0-9]|2[0-3]):[0-5][0-9]$/'],
            'redemption_threshold' => 'nullable|integer|min:1|max:9999',
            'redemption_reward' => 'nullable|string|max:255',
            'operation_hours' => 'nullable|string',
            'closures' => 'nullable|string|max:10000',
            'phone' => 'nullable|string|max:20',
            'business_type' => ['nullable', Rule::in(Shop::BUSINESS_TYPES)],
            'notification_sound' => 'nullable|file|mimes:mp3,wav,ogg,m4a,aac|max:2048',
        ];
    }
}
