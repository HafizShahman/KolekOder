<?php

namespace App\Domain\Billing;

use App\Models\Plan;
use App\Models\Shop;

/**
 * What a shop's plan allows. Shops not on a plan yet (the live shops before
 * plans) keep everything they had: config seats, KDS, tables and tiers.
 */
class PlanLimits
{
    public function for(Shop $shop): array
    {
        $plan = $shop->plan;
        if (! $plan) {
            return array_merge(Plan::LIMITS, [
                'staff_seats' => max(0, (int) config('kolekoder.staff_seats', 5) - 1),
                'kds' => true,
                'tables' => true,
                'customer_tiers' => true,
                'insights' => 'full',
            ]);
        }

        return array_merge(Plan::LIMITS, $plan->limits ?? []);
    }

    public function allows(Shop $shop, string $feature): bool
    {
        return (bool) ($this->for($shop)[$feature] ?? false);
    }

    /** Seats including the owner; null = unlimited. */
    public function seats(Shop $shop): ?int
    {
        $staff = $this->for($shop)['staff_seats'];

        return $staff === null ? null : (int) $staff + 1;
    }
}
