<?php

namespace App\Domain\Loyalty;

use App\Models\Customer;
use App\Models\Order;

/**
 * Loyalty stamps ("collect_points"): one stamp per cup on a completed order.
 */
class StampService
{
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
    public function applyStatusTransition(Order $order, string $from, string $to): void
    {
        if (! $order->customer_id || $from === $to) {
            return;
        }

        $customer = $order->customer;
        if (! $customer) {
            return;
        }

        if ($to === 'completed') {
            $this->award($customer, (int) $order->total_cups);
        } elseif ($from === 'completed') {
            $this->reverse($customer, (int) $order->total_cups);
        }
    }

    /**
     * Rebuild every customer's balance from their completed orders.
     *
     * @return int number of customers whose balance changed
     */
    public function recalculateAll(): int
    {
        $changed = 0;

        foreach (Customer::all() as $customer) {
            $expected = (int) Order::where('customer_id', $customer->id)
                ->where('status', 'completed')
                ->sum('total_cups');

            if ($customer->collect_points !== $expected) {
                $customer->update(['collect_points' => $expected]);
                $changed++;
            }
        }

        return $changed;
    }
}
