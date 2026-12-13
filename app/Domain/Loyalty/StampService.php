<?php

namespace App\Domain\Loyalty;

use App\Domain\Orders\OrderStatus;
use App\Jobs\SendPush;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Shop;

/**
 * Loyalty stamps ("collect_points"): one stamp per item on a completed order,
 * changed by the customer's tier and running promos (PromoEngine). What an
 * order earned is kept on it (stamps_awarded) so it can be taken back exactly.
 */
class StampService
{
    public function __construct(private PromoEngine $promos) {}

    public function award(Customer $customer, int $stamps): void
    {
        if ($stamps > 0) {
            $customer->increment('collect_points', $stamps);
        }
    }

    /** Take stamps back, never leaving the customer below zero. */
    public function reverse(Customer $customer, int $stamps): void
    {
        $amount = min($stamps, (int) $customer->collect_points);

        if ($amount > 0) {
            $customer->decrement('collect_points', $amount);
        }
    }

    /**
     * Apply the stamp rule for an order moving between statuses: award on the
     * transition into "completed", reverse when leaving it.
     */
    public function applyStatusTransition(Order $order, OrderStatus $from, OrderStatus $to): void
    {
        if (! $order->customer_id || $from === $to) {
            return;
        }

        $customer = $order->customer;
        if (! $customer) {
            return;
        }

        if ($to === OrderStatus::Completed) {
            $this->awardOrder($order, $customer);
        } elseif ($from === OrderStatus::Completed) {
            $this->reverse($customer, $order->stamps_awarded ?? (int) $order->total_cups);
        }
    }

    /** Work out and give the stamps a completed order earns; returns them. */
    public function awardOrder(Order $order, Customer $customer): int
    {
        ['stamps' => $stamps, 'applied' => $applied] = $this->promos->stampsFor($order, $customer);
        $order->forceFill(['stamps_awarded' => $stamps, 'promos_applied' => $applied ?: null])->save();
        $before = (int) $customer->collect_points;
        $this->award($customer, $stamps);
        $this->pushIfRewardUnlocked($customer, $before, $before + max(0, $stamps));

        return $stamps;
    }

    /**
     * Rebuild every customer's balance: stamps from completed orders, minus
     * rewards redeemed, plus or minus manual adjustments.
     *
     * @return int number of customers whose balance changed
     */
    public function recalculateAll(): int
    {
        $changed = 0;

        foreach (Customer::all() as $customer) {
            $expected = max(0, (int) Order::where('customer_id', $customer->id)
                ->where('status', OrderStatus::Completed)
                ->selectRaw('COALESCE(SUM(COALESCE(stamps_awarded, total_cups)), 0) as s')->value('s')
                - (int) $customer->redemptions()->where('status', 'used')->sum('points_used')
                + (int) $customer->stampAdjustments()->sum('amount'));

            if ($customer->collect_points !== $expected) {
                $customer->update(['collect_points' => $expected]);
                $changed++;
            }
        }

        return $changed;
    }

    /** The card just filled up: tell a signed-in customer their reward is ready. */
    private function pushIfRewardUnlocked(Customer $customer, int $before, int $after): void
    {
        if (! $customer->user_id) {
            return;
        }
        // Read the shop without setting $customer->shop (it would leak into responses).
        $shop = Shop::whereKey($customer->shop_id)->first(['id', 'shop_name', 'initial', 'redemption_threshold', 'redemption_reward']);
        $threshold = (int) ($shop?->redemption_threshold ?? 0);
        if ($threshold < 1 || $before >= $threshold || $after < $threshold) {
            return;
        }

        SendPush::dispatch($customer->user_id, 'rewards', [
            'title' => 'Reward unlocked',
            'body' => trim("{$after} stamps at {$shop->shop_name}. ".($shop->redemption_reward ? "Redeem: {$shop->redemption_reward}." : '')),
            'url' => '/customer/rewards',
            'tag' => "reward-{$shop->id}",
        ])->afterCommit();
    }
}
