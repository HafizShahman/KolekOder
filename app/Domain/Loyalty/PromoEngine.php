<?php

namespace App\Domain\Loyalty;

use App\Domain\Orders\OrderStatus;
use App\Models\Customer;
use App\Models\LoyaltyTier;
use App\Models\Order;
use App\Models\Shop;
use Illuminate\Support\Carbon;

/**
 * Works out how many stamps a completed order earns: one per item, times the
 * customer's tier and any multiplier promo running that day, plus bonus,
 * first-order and birthday-week promos.
 */
class PromoEngine
{
    /** @return array{stamps: int, applied: list<string>} */
    public function stampsFor(Order $order, Customer $customer, ?Carbon $at = null): array
    {
        $at ??= now();
        $base = (int) $order->total_cups;
        if ($base <= 0) {
            return ['stamps' => 0, 'applied' => []];
        }

        $applied = [];
        $multiplier = 1.0;

        // The tier the customer had before this order.
        $tier = $this->tierFor($customer, $this->yearlyStamps($customer, except: $order));
        if ($tier && $tier->multiplier > 1) {
            $multiplier *= $tier->multiplier;
            $applied[] = "{$tier->name} ×".rtrim(rtrim(number_format($tier->multiplier, 2), '0'), '.');
        }

        $bonus = 0;
        $promos = $order->shop->promos()->where('type', '!=', 'voucher')->where('is_active', true)->get()
            ->filter(fn ($p) => $p->runsOn($at));

        // Only the biggest multiplier promo counts.
        $best = $promos->where('type', 'multiplier')->sortByDesc('multiplier')->first();
        if ($best && $best->multiplier > 1) {
            $multiplier *= $best->multiplier;
            $applied[] = $best->name;
        }

        foreach ($promos->where('type', 'bonus') as $p) {
            $bonus += (int) $p->bonus_stamps;
            $applied[] = $p->name;
        }

        $first = $promos->firstWhere('type', 'first_order');
        if ($first && ! $this->hasEarlierCompletedOrder($customer, $order)) {
            $bonus += (int) $first->bonus_stamps;
            $applied[] = $first->name;
        }

        $birthday = $promos->firstWhere('type', 'birthday');
        if ($birthday && $this->inBirthdayWeek($customer, $at) && ! $this->hadBirthdayBonus($customer, $order, $birthday->name, $at)) {
            $bonus += (int) $birthday->bonus_stamps;
            $applied[] = $birthday->name;
        }

        return ['stamps' => (int) round($base * $multiplier) + $bonus, 'applied' => $applied];
    }

    /** Stamps the customer earned from orders in the last 12 months. */
    public function yearlyStamps(Customer $customer, ?Order $except = null): int
    {
        return (int) Order::where('customer_id', $customer->id)
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->where('status', OrderStatus::Completed)
            ->where('created_at', '>=', now()->subYear())
            ->selectRaw('COALESCE(SUM(COALESCE(stamps_awarded, total_cups)), 0) as s')
            ->value('s');
    }

    public function tierFor(Customer $customer, ?int $yearly = null): ?LoyaltyTier
    {
        $tiers = $this->tiers($customer);
        if ($tiers->isEmpty()) {
            return null;
        }
        $yearly ??= $this->yearlyStamps($customer);

        return $tiers->filter(fn ($t) => $yearly >= $t->min_stamps)->sortByDesc('min_stamps')->first();
    }

    /** @return array{tier: ?LoyaltyTier, next: ?LoyaltyTier, yearly: int} */
    public function tierProgress(Customer $customer): array
    {
        $yearly = $this->yearlyStamps($customer);
        $tier = $this->tierFor($customer, $yearly);
        $next = $this->tiers($customer)->first(fn ($t) => $t->min_stamps > $yearly);

        return ['tier' => $tier, 'next' => $next, 'yearly' => $yearly];
    }

    /** Running promos customers should see on the shop's menu. */
    public function visiblePromos(Shop $shop, ?Carbon $at = null)
    {
        $at ??= now();

        return $shop->promos()->where('type', '!=', 'voucher')->where('is_active', true)->get()
            ->filter(fn ($p) => $p->runsOn($at))->values();
    }

    /** Loaded without touching $customer->shop, so resources do not pick the shop up. */
    private function tiers(Customer $customer)
    {
        return LoyaltyTier::where('shop_id', $customer->shop_id)->orderBy('min_stamps')->get();
    }

    private function hasEarlierCompletedOrder(Customer $customer, Order $order): bool
    {
        return Order::where('customer_id', $customer->id)->whereKeyNot($order->id)
            ->where('status', OrderStatus::Completed)->exists();
    }

    private function inBirthdayWeek(Customer $customer, Carbon $at): bool
    {
        $birthday = $customer->user?->birthday;
        if (! $birthday) {
            return false;
        }
        $thisYear = Carbon::create($at->year, $birthday->month, min($birthday->day, Carbon::create($at->year, $birthday->month)->daysInMonth));

        return abs($thisYear->startOfDay()->diffInDays($at->copy()->startOfDay(), false)) <= 3;
    }

    /** The birthday bonus is given once a year. */
    private function hadBirthdayBonus(Customer $customer, Order $order, string $name, Carbon $at): bool
    {
        return Order::where('customer_id', $customer->id)->whereKeyNot($order->id)
            ->where('status', OrderStatus::Completed)
            ->where('created_at', '>=', $at->copy()->subDays(10))
            ->whereNotNull('promos_applied')->get()
            ->contains(fn ($o) => in_array($name, $o->promos_applied ?? [], true));
    }
}
