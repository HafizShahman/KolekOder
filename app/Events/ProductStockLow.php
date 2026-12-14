<?php

namespace App\Events;

use App\Models\Product;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** A tracked product fell to its low-stock threshold, or ran out. */
class ProductStockLow implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public Product $product) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("shop.{$this->product->shop_id}")];
    }

    public function broadcastAs(): string
    {
        return 'ProductStockLow';
    }

    public function broadcastWith(): array
    {
        return ['product' => [
            'id' => $this->product->id,
            'name' => $this->product->name,
            'stock_qty' => $this->product->stock_qty,
            'low_stock_threshold' => $this->product->low_stock_threshold,
            'is_sold_out' => $this->product->is_sold_out,
        ]];
    }
}
