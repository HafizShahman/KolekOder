<?php

namespace App\Events;

use App\Models\Redemption;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The shop applied a customer's code: their open redeem screen switches to
 * "code used" without a refresh. Sent on the customer's own private channel.
 */
class RedemptionUsed implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public Redemption $redemption) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("customer.{$this->redemption->customer->user_id}")];
    }

    public function broadcastAs(): string
    {
        return 'RedemptionUsed';
    }

    public function broadcastWith(): array
    {
        return ['redemption' => [
            'id' => $this->redemption->id,
            'shop_id' => $this->redemption->shop_id,
            'redemption_code' => $this->redemption->redemption_code,
            'status' => $this->redemption->status,
            'remaining_points' => $this->redemption->customer->collect_points,
        ]];
    }
}
