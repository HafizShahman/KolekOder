<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create one table (label), several (prefix + from + count), or update one. */
class TableRequest extends FormRequest
{
    public function rules(): array
    {
        $shopId = $this->user()->shop?->id;
        $table = $this->route('table');
        $unique = Rule::unique('shop_tables', 'label')->where('shop_id', $shopId)->ignore($table?->id);

        if ($this->has('count')) {
            return [
                'prefix' => 'nullable|string|max:20',
                'from' => 'required|integer|min:0|max:9999',
                'count' => 'required|integer|min:1|max:100',
            ];
        }

        return [
            'label' => [$table ? 'sometimes' : 'required', 'string', 'max:40', $unique],
            'is_active' => 'sometimes|boolean',
        ];
    }
}
