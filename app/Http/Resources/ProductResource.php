<?php

namespace App\Http\Resources;

class ProductResource extends ModelResource
{
    protected array $fields = ['id', 'shop_id', 'name', 'price', 'image', 'is_available', 'sort_order', 'created_at', 'updated_at'];

    protected array $relations = [
        'variants' => ProductVariantResource::class,
        'addons' => ProductAddonResource::class,
    ];
}
