<?php

namespace App\Http\Resources;

class ShopResource extends ModelResource
{
    protected array $fields = [
        'id', 'user_id', 'shop_name', 'initial', 'shop_logo', 'notification_sound', 'shop_address',
        'color_setting', 'day_start_time', 'operation_hours', 'is_active',
        'redemption_threshold', 'redemption_reward', 'created_at', 'updated_at',
        'orders_count', 'products_count', 'customers_count',
    ];

    protected array $relations = ['user' => UserResource::class];
}
