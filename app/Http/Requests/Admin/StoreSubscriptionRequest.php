<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreSubscriptionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'amount' => 'required|numeric|min:0',
            'payment_date' => 'required|date',
            'valid_until' => 'required|date|after_or_equal:payment_date',
            'notes' => 'nullable|string',
        ];
    }
}
