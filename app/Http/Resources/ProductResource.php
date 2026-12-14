<?php

namespace App\Http\Resources;

class ProductResource extends ModelResource
{
    protected array $fields = [
        'id', 'shop_id', 'category_id', 'name', 'price', 'image', 'is_available', 'sort_order',
        'is_sold_out', 'stock_qty', 'low_stock_threshold', 'created_at', 'updated_at',
    ];

    protected array $relations = [
        'variants' => ProductVariantResource::class,
        'addons' => ProductAddonResource::class,
    ];
}
