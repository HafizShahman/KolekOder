<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePreferencesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s]{6,20}$/'],
            'birthday' => 'sometimes|nullable|date|before:today|after:1900-01-01',
            'notifications' => 'sometimes|array',
            'notifications.order_ready' => 'sometimes|boolean',
            'notifications.rewards' => 'sometimes|boolean',
            'notifications.promos' => 'sometimes|boolean',
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Use numbers only, like 012-345 6789.'];
    }
}
