<?php

namespace App\Http\Resources;

class CategoryResource extends ModelResource
{
    protected array $fields = ['id', 'shop_id', 'name', 'sort_order', 'products_count', 'created_at', 'updated_at'];
}
