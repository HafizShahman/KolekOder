<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A menu section (Coffee, Non-coffee, Food…) shown as a tab on the storefront. */
class Category extends Model
{
    use HasFactory;

    protected $fillable = ['shop_id', 'name', 'sort_order'];

    protected $casts = ['sort_order' => 'integer'];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
