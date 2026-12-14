<?php

namespace App\Http\Resources;

class RedemptionResource extends ModelResource
{
    protected array $fields = [
        'id', 'customer_id', 'shop_id', 'points_used', 'redemption_code', 'status', 'order_id', 'applied_by', 'expires_at',
        'created_at', 'updated_at',
    ];

    protected array $relations = [
        'customer' => CustomerResource::class,
        'shop' => ShopResource::class,
        'order' => OrderResource::class,
        'applier' => StaffUserResource::class,
    ];
}
