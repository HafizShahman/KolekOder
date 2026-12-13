<?php

namespace App\Http\Requests\Shop;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('order'));
    }

    public function rules(): array
    {
        return [
            'status' => 'required|in:pending,preparing,completed,cancelled',
        ];
    }
}
