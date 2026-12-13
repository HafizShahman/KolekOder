<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A customer level (Member, Silver, Gold) reached by stamps earned in the last 12 months. */
class LoyaltyTier extends Model
{
    protected $fillable = ['shop_id', 'name', 'min_stamps', 'multiplier', 'perks', 'sort_order'];

    protected $casts = ['min_stamps' => 'integer', 'multiplier' => 'float', 'sort_order' => 'integer'];
}
