<?php

namespace App\Http\Resources;

class FavoriteOrderResource extends ModelResource
{
    protected array $fields = ['id', 'customer_id', 'name', 'order_data', 'created_at', 'updated_at'];
}
