<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A SaaS tier a shop subscribes to. Promos, vouchers, stamps, counter orders
 * and pickup times are on every tier, so they have no limit key.
 */
class Plan extends Model
{
    use HasFactory;

    /** Limit keys and their defaults. staff_seats null = unlimited. */
    public const LIMITS = [
        'staff_seats' => 0,
        'outlets' => 1,
        'kds' => false,
        'tables' => false,
        'customer_tiers' => false,
        'insights' => 'basic',
        'delivery' => false,
        'audit_log' => false,
    ];

    protected $fillable = ['name', 'slug', 'description', 'price', 'trial_days', 'limits', 'is_active', 'sort_order'];

    protected $casts = [
        'price' => 'decimal:2',
        'trial_days' => 'integer',
        'limits' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function shops(): HasMany
    {
        return $this->hasMany(Shop::class);
    }
}
