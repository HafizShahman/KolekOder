<?php

namespace App\Http\Resources;

class ShopSubscriptionResource extends ModelResource
{
    protected array $fields = ['id', 'shop_id', 'amount', 'payment_date', 'valid_until', 'grace_until', 'plan_id', 'status', 'notes', 'created_at', 'updated_at'];
}
