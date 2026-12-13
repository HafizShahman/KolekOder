<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/** A row on the Staff screen. */
class ShopStaffResource extends ModelResource
{
    protected array $fields = ['id', 'shop_id', 'user_id', 'role', 'status', 'invited_at', 'joined_at', 'last_active_at', 'orders_handled_30d', 'created_at'];

    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'name' => $this->resource->user?->name,
            'email' => $this->resource->user?->email,
        ];
    }
}
