<?php

namespace App\Http\Resources;

class ShopTableResource extends ModelResource
{
    protected array $fields = ['id', 'shop_id', 'label', 'qr_token', 'is_active', 'sort_order'];
}
