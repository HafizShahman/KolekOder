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
                $order->order_number = static::nextOrderNumber($order, $shop);
            }
        });
    }

    /**
     * Next free order number for the order's shop and business date: INITIAL-DDMM-NNNN.
     *
     * The sequence follows the stored business_date, so an order taken outside the
     * shop's opening hours (say 00:49 after a 23:59 close) still counts. It continues
     * from the highest number already used, so a deleted order never frees a number,
     * and it steps past any number already taken, because the column is unique across
     * every shop and the code carries no year.
     */
    protected static function nextOrderNumber(Order $order, ?Shop $shop): string
    {
        $prefix = strtoupper($shop?->initial ?: 'ORD').'-'
            .Carbon::parse($order->business_date)->format('dm').'-';

        $used = static::query()
            ->where('shop_id', $order->shop_id)
            ->whereDate('business_date', Carbon::parse($order->business_date)->toDateString())
            ->where('order_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->pluck('order_number');

        $next = $used->map(fn ($n) => (int) substr($n, strlen($prefix)))->max() + 1;

        while (static::query()->where('order_number', $prefix.str_pad($next, 4, '0', STR_PAD_LEFT))->exists()) {
            $next++;
        }

        return $prefix.str_pad($next, 4, '0', STR_PAD_LEFT);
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
