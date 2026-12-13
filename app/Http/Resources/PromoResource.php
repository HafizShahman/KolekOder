<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class PromoResource extends ModelResource
{
    protected array $fields = [
        'id', 'name', 'type', 'description', 'multiplier', 'bonus_stamps', 'weekdays', 'code', 'discount_type', 'discount_value',
        'min_spend', 'max_uses', 'uses', 'starts_at', 'ends_at', 'is_active', 'created_at',
    ];

    public function toArray(Request $request): array
    {
        return parent::toArray($request) + ['state' => $this->resource->stateAt()];
    }
}
