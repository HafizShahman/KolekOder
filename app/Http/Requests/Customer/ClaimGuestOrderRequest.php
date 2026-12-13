<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class ClaimGuestOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'order_id' => 'required|integer',
            'tracking_token' => 'required|string',
        ];
    }
}
