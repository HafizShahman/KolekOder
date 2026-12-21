<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;

class OrderingSettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tables_enabled' => 'sometimes|boolean',
            'pickup_scheduling_enabled' => 'sometimes|boolean',
            'pickup_slot_minutes' => 'sometimes|integer|in:5,10,15,20,30,60',
            'pickup_lead_minutes' => 'sometimes|integer|min:0|max:1440',
            'pickup_slot_capacity' => 'sometimes|nullable|integer|min:1|max:500',
            // New → Ready → Collected, for shops where one person makes and hands over.
            'skip_preparing' => 'sometimes|boolean',
        ];
    }
}
