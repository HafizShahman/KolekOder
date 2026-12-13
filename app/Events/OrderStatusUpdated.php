<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderStatusUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Order $order) {}

    /**
     * The public order channel (no auth; the customer's tracking page) and
     * the shop's private channel, so every staff screen stays in step.
     */
    public function broadcastOn(): array
    {
        return [
            new Channel("orders.{$this->order->id}"),
            new PrivateChannel("shop.{$this->order->shop_id}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'OrderStatusUpdated';
    }

    /**
     * Only broadcast non-sensitive status fields. This is a public channel,
     * so never expose customer details, notes, or item data here.
     */
    public function broadcastWith(): array
    {
        return [
            'order' => [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'status' => $this->order->status,
                'payment_status' => $this->order->payment_status,
                'preparing_at' => $this->order->preparing_at,
                'ready_at' => $this->order->ready_at,
                'completed_at' => $this->order->completed_at,
                'cancelled_at' => $this->order->cancelled_at,
                'updated_at' => $this->order->updated_at,
            ],
        ];
    }
}
