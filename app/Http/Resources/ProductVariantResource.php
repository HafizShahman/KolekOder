<?php

namespace App\Http\Resources;

class ProductVariantResource extends ModelResource
{
    protected array $fields = ['id', 'product_id', 'name', 'price_modifier', 'is_default', 'is_sold_out', 'created_at', 'updated_at'];
}
