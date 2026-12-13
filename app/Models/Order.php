<?php

namespace App\Models;

use App\Domain\Orders\OrderStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;

    protected $fillable = ['customer_id', 'shop_id', 'order_number', 'type', 'total_amount', 'total_cups', 'status', 'notes', 'is_archived', 'business_date', 'tracking_token'];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'is_archived' => 'boolean',
        'business_date' => 'date:Y-m-d',
        'status' => OrderStatus::class,
    ];

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $shop = $order->shop;
            $now = now();
            
            // Calculate business date if not set
            if (empty($order->business_date)) {
                if ($shop) {
                    $order->business_date = $shop->getBusinessDate($now);
                } else {
                    $dayStartTime = '00:00';
                    $currentTime = $now->format('H:i');
                    if ($currentTime < $dayStartTime) {
                        $order->business_date = $now->copy()->subDay()->toDateString();
                    } else {
                        $order->business_date = $now->toDateString();
                    }
                }
            }

            if (empty($order->order_number)) {
                $shopInitial = $shop?->initial ?: 'ORD';
                $businessDate = \Illuminate\Support\Carbon::parse($order->business_date);
                $dateCode = $businessDate->format('dm');
                
                if ($shop) {
                    [$start, $end] = $shop->getShiftRangeForBusinessDate($businessDate);
                } else {
                    $start = $businessDate->copy()->startOfDay();
                    $end = $start->copy()->addDay();
                }
                
                $shiftCount = static::lockForUpdate()
                    ->where('shop_id', $order->shop_id)
                    ->where('created_at', '>=', $start)
                    ->where('created_at', '<', $end)
                    ->count() + 1;

                $order->order_number = strtoupper($shopInitial) . '-' . $dateCode . '-' . str_pad($shiftCount, 4, '0', STR_PAD_LEFT);
            }
        });
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
