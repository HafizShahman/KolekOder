<?php

namespace App\Http\Resources;

class ProductAddonResource extends ModelResource
{
    protected array $fields = ['id', 'product_id', 'name', 'price', 'created_at', 'updated_at'];
}
