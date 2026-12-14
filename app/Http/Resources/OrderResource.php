<?php

namespace App\Http\Resources;

class OrderResource extends ModelResource
{
    protected array $fields = [
        'id', 'shop_id', 'customer_id', 'handled_by', 'table_id', 'fulfilment', 'pickup_at', 'payment_status', 'payment_method', 'paid_at', 'order_number', 'business_date', 'type', 'total_amount', 'total_cups', 'stamps_awarded', 'promos_applied', 'discount_amount',
        'status', 'preparing_at', 'ready_at', 'completed_at', 'cancelled_at', 'is_archived', 'tracking_token', 'notes', 'created_at', 'updated_at',
    ];

    protected array $relations = [
        'shop' => ShopResource::class,
        'customer' => CustomerResource::class,
        'items' => OrderItemResource::class,
        'handler' => StaffUserResource::class,
        'table' => ShopTableResource::class,
        'voucher' => VoucherResource::class,
    ];
}
