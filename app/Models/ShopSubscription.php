<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ShopSubscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'shop_id',
        'plan_id',
        'amount',
        'payment_date',
        'valid_until',
        'grace_until',
        'status',
        'notes',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'valid_until' => 'date',
        'grace_until' => 'date',
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }
}
