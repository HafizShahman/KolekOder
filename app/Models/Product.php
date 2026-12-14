<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'shop_id', 'category_id', 'name', 'price', 'image', 'is_available', 'sort_order',
        'is_sold_out', 'stock_qty', 'low_stock_threshold',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'is_available' => 'boolean',
        'sort_order' => 'integer',
        'category_id' => 'integer',
        'is_sold_out' => 'boolean',
        'stock_qty' => 'integer',
        'low_stock_threshold' => 'integer',
    ];

    /** Tracked stock at or below the shop's threshold (but not yet out). */
    public function isLowStock(): bool
    {
        return $this->stock_qty !== null
            && $this->low_stock_threshold !== null
            && $this->stock_qty > 0
            && $this->stock_qty <= $this->low_stock_threshold;
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function addons(): HasMany
    {
        return $this->hasMany(ProductAddon::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
