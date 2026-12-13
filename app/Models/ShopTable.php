<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ShopTable extends Model
{
    use HasFactory;

    protected $fillable = ['shop_id', 'label', 'qr_token', 'is_active', 'sort_order'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    protected static function booted(): void
    {
        static::creating(fn (ShopTable $t) => $t->qr_token ??= self::newToken());
    }

    public static function newToken(): string
    {
        return Str::lower(Str::random(20));
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
