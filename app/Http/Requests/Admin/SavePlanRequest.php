<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SavePlanRequest extends FormRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => "$required|string|max:60",
            'slug' => 'sometimes|string|max:60',
            'description' => 'nullable|string|max:255',
            'price' => "$required|numeric|min:0|max:99999",
            'trial_days' => 'sometimes|integer|min:0|max:365',
            'is_active' => 'sometimes|boolean',
            'sort_order' => 'sometimes|integer|min:0',
            'limits' => 'sometimes|array',
            'limits.staff_seats' => 'nullable|integer|min:0|max:999',
            'limits.outlets' => 'sometimes|integer|min:1|max:99',
            'limits.kds' => 'sometimes|boolean',
            'limits.tables' => 'sometimes|boolean',
            'limits.customer_tiers' => 'sometimes|boolean',
            'limits.insights' => 'sometimes|in:basic,full',
            'limits.delivery' => 'sometimes|boolean',
            'limits.audit_log' => 'sometimes|boolean',
        ];
    }
}
