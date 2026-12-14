<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A shop's own Billplz account. Keys are encrypted and never sent to the browser. */
class ShopPaymentAccount extends Model
{
    protected $fillable = ['shop_id', 'gateway', 'api_key', 'x_signature_key', 'collection_id', 'sandbox', 'is_active', 'verified_at'];

    protected $hidden = ['api_key', 'x_signature_key'];

    protected $attributes = ['gateway' => 'billplz', 'sandbox' => false, 'is_active' => true];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'x_signature_key' => 'encrypted',
            'sandbox' => 'boolean',
            'is_active' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
