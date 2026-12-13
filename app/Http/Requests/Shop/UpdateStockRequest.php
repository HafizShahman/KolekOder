<?php

namespace App\Http\Requests\Shop;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Any of: is_sold_out (manual flag), stock_qty + low_stock_threshold
 * (null stock_qty stops tracking).
 */
class UpdateStockRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('product'));
    }

    public function rules(): array
    {
        return [
            'is_sold_out' => 'sometimes|boolean',
            'stock_qty' => 'sometimes|nullable|integer|min:0|max:100000',
            'low_stock_threshold' => 'sometimes|nullable|integer|min:0|max:100000',
        ];
    }
}
