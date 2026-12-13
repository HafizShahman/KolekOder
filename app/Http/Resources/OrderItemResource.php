<?php

namespace App\Http\Resources;

class OrderItemResource extends ModelResource
{
    protected array $fields = [
        'id', 'order_id', 'product_id', 'quantity', 'unit_price', 'subtotal', 'variant', 'addons', 'note',
        'created_at', 'updated_at',
    ];

    protected array $relations = ['product' => ProductResource::class];
}
