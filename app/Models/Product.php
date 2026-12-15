<?php

namespace App\Models;

use App\Domain\Catalog\ProductImage;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'shop_id', 'category_id', 'name', 'price', 'image_path', 'is_available', 'sort_order',
        'is_sold_out', 'stock_qty', 'low_stock_threshold',
    ];

    /**
     * The API has always sent the photo as "image"; it is now the public URL
     * of the file at image_path instead of a base64 data URI.
     */
    protected $appends = ['image'];

    protected $hidden = ['image_path'];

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

    protected function image(): Attribute
    {
        return Attribute::get(fn () => app(ProductImage::class)->url($this->image_path));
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
