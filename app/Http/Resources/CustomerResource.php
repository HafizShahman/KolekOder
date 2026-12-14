<?php

namespace App\Http\Resources;

class CustomerResource extends ModelResource
{
    protected array $fields = [
        'id', 'user_id', 'shop_id', 'name', 'phone', 'notes', 'collect_points', 'created_at', 'updated_at',
        'orders_count', 'total_spent', 'visits', 'last_visit_at', 'favourite_item',
    ];

    protected array $relations = ['shop' => ShopResource::class];
}
