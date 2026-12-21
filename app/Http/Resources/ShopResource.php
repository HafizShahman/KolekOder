<?php

namespace App\Http\Resources;

class ShopResource extends ModelResource
{
    protected array $fields = [
        'id', 'user_id', 'shop_name', 'initial', 'shop_logo', 'notification_sound', 'shop_address',
        'color_setting', 'day_start_time', 'operation_hours', 'closures', 'phone', 'business_type', 'onboarded_at', 'pay_at_counter', 'counter_card', 'counter_qr', 'duitnow_qr', 'plan_id', 'is_active',
        'redemption_threshold', 'redemption_reward', 'tables_enabled', 'pickup_scheduling_enabled',
        'pickup_slot_minutes', 'pickup_lead_minutes', 'pickup_slot_capacity', 'skip_preparing', 'created_at', 'updated_at',
        'orders_count', 'products_count', 'customers_count',
    ];

    protected array $relations = ['user' => UserResource::class];
}
