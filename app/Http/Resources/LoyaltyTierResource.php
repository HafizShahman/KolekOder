<?php

namespace App\Http\Resources;

class LoyaltyTierResource extends ModelResource
{
    protected array $fields = ['id', 'name', 'min_stamps', 'multiplier', 'perks', 'sort_order'];
}
