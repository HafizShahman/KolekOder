<?php

namespace App\Http\Resources;

class PlanResource extends ModelResource
{
    protected array $fields = ['id', 'name', 'slug', 'description', 'price', 'trial_days', 'limits', 'is_active', 'sort_order', 'shops_count', 'created_at', 'updated_at'];
}
