<?php

namespace App\Models;

use App\Domain\Orders\OrderStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Order extends Model
{
    use HasFactory;

    protected $fillable = ['customer_id', 'handled_by', 'table_id', 'fulfilment', 'pickup_at', 'payment_status', 'payment_method', 'paid_at', 'shop_id', 'order_number', 'type', 'total_amount', 'total_cups', 'stamps_awarded', 'promos_applied', 'voucher_id', 'discount_amount', 'status', 'notes', 'is_archived', 'business_date', 'tracking_token', 'preparing_at', 'ready_at', 'completed_at', 'cancelled_at'];

    protected $casts = [
        'pickup_at' => 'datetime',
        'paid_at' => 'datetime',
        'total_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'stamps_awarded' => 'integer',
        'promos_applied' => 'array',
        'is_archived' => 'boolean',
        'business_date' => 'date:Y-m-d',
        'status' => OrderStatus::class,
        'preparing_at' => 'datetime',
        'ready_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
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
                $businessDate = Carbon::parse($order->business_date);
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

                $order->order_number = strtoupper($shopInitial).'-'.$dateCode.'-'.str_pad($shiftCount, 4, '0', STR_PAD_LEFT);
            }
        });
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Promo::class, 'voucher_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** The staff member who took or first worked on the order. */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(ShopTable::class, 'table_id');
    }
}
