<?php

namespace App\Domain\Analytics;

use App\Models\Order;
use App\Models\Product;
use App\Models\Redemption;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Shop › Overview (Design A "Main"): today's (or this week's / month's)
 * numbers against the period before, recent orders, sales this week and
 * the things that need someone now. Open to every member of the shop.
 */
class ShopOverview
{
    public const RANGES = ['today', '7d', '30d'];

    public function report(Shop $shop, string $range): array
    {
        $today = CarbonImmutable::parse($shop->getBusinessDate());
        // Today compares with the same weekday last week; longer ranges with the period before.
        [$from, $to, $prevFrom, $prevTo] = match ($range) {
            '7d' => [$today->subDays(6), $today, $today->subDays(13), $today->subDays(7)],
            '30d' => [$today->subDays(29), $today, $today->subDays(59), $today->subDays(30)],
            default => [$today, $today, $today->subWeek(), $today->subWeek()],
        };

        $now = $this->totals($shop, $from, $to);
        $before = $this->totals($shop, $prevFrom, $prevTo);

        return [
            'range' => $range,
            'business_date' => $today->toDateString(),
            'compare_to' => $range === 'today' ? $prevFrom->toDateString() : null,
            'kpis' => [
                'revenue' => ['value' => $now['revenue'], 'previous' => $before['revenue']],
                'orders' => ['value' => $now['orders'], 'previous' => $before['orders'], 'in_progress' => $this->inProgress($shop)],
                'average_order' => ['value' => $now['aov'], 'previous' => $before['aov']],
                'repeat_customers' => ['share' => $this->repeatShare($shop, $from, $to), 'members_active' => $this->activeMembers($shop, $today)],
            ],
            'live' => $this->live($shop),
            'recent_orders' => $this->recent($shop),
            'week' => $this->week($shop, $today),
            'attention' => $this->attention($shop),
        ];
    }

    private function completed(Shop $shop, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Order::where('shop_id', $shop->id)->where('status', 'completed')
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()]);
    }

    private function totals(Shop $shop, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = $this->completed($shop, $from, $to)->selectRaw('COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as revenue')->toBase()->first();
        $orders = (int) $row->orders;
        $revenue = round((float) $row->revenue, 2);

        return ['orders' => $orders, 'revenue' => $revenue, 'aov' => $orders ? round($revenue / $orders, 2) : 0.0];
    }

    /** Orders in the shop right now, by status (tablet and phone "Live orders"). */
    private function live(Shop $shop): array
    {
        $counts = Order::where('shop_id', $shop->id)->whereIn('status', ['pending', 'preparing', 'ready'])
            ->where('payment_status', '!=', 'awaiting')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return ['pending' => (int) ($counts['pending'] ?? 0), 'preparing' => (int) ($counts['preparing'] ?? 0), 'ready' => (int) ($counts['ready'] ?? 0)];
    }

    private function inProgress(Shop $shop): int
    {
        return Order::where('shop_id', $shop->id)->whereIn('status', ['pending', 'preparing', 'ready'])
            ->where('payment_status', '!=', 'awaiting')->count();
    }

    /** Share of the period's known customers who had ordered here before it started. */
    private function repeatShare(Shop $shop, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $customers = $this->completed($shop, $from, $to)->whereNotNull('customer_id')->distinct()->pluck('customer_id');
        if ($customers->isEmpty()) {
            return 0;
        }
        $returning = Order::where('shop_id', $shop->id)->where('status', 'completed')
            ->where('business_date', '<', $from->toDateString())
            ->whereIn('customer_id', $customers)->distinct()->count('customer_id');

        return (int) round($returning / $customers->count() * 100);
    }

    /** Loyalty members with a completed order in the last 30 days. */
    private function activeMembers(Shop $shop, CarbonImmutable $today): int
    {
        return $this->completed($shop, $today->subDays(29), $today)->whereNotNull('customer_id')->distinct()->count('customer_id');
    }

    private function recent(Shop $shop): array
    {
        return Order::where('shop_id', $shop->id)->where('payment_status', '!=', 'awaiting')
            ->with(['customer:id,name', 'table:id,label'])
            ->latest('id')->limit(6)->get()
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'customer' => $o->customer?->name,
                'fulfilment' => $o->fulfilment,
                'table' => $o->table?->label,
                'pickup_at' => $o->pickup_at?->toIso8601String(),
                'payment_method' => $o->payment_method,
                'payment_status' => $o->payment_status,
                'total' => round((float) $o->total_amount, 2),
                'status' => $o->status->value,
                'created_at' => $o->created_at?->toIso8601String(),
            ])->all();
    }

    /** The last 7 business days, oldest first; today is last. */
    private function week(Shop $shop, CarbonImmutable $today): array
    {
        $days = $this->completed($shop, $today->subDays(6), $today)
            ->selectRaw('business_date as d, SUM(total_amount) as revenue')->groupBy('business_date')->toBase()->get()
            ->mapWithKeys(fn ($r) => [substr((string) $r->d, 0, 10) => round((float) $r->revenue, 2)]);

        return collect(range(6, 0))->map(function (int $back) use ($today, $days) {
            $d = $today->subDays($back);

            return ['date' => $d->toDateString(), 'revenue' => $days[$d->toDateString()] ?? 0.0, 'today' => $back === 0];
        })->all();
    }

    private function attention(Shop $shop): array
    {
        $items = [];
        Product::where('shop_id', $shop->id)->where('is_available', true)
            ->where(fn ($q) => $q->where('is_sold_out', true)->orWhere('stock_qty', '<=', 0)->orWhereColumn('stock_qty', '<=', 'low_stock_threshold'))
            ->orderBy('name')->limit(5)->get()
            ->each(function (Product $p) use (&$items) {
                $out = $p->is_sold_out || ($p->stock_qty !== null && $p->stock_qty <= 0);
                if (! $out && ! $p->isLowStock()) {
                    return;
                }
                $items[] = $out
                    ? ['kind' => 'sold_out', 'product_id' => $p->id, 'label' => $p->name, 'manual' => (bool) $p->is_sold_out]
                    : ['kind' => 'low_stock', 'product_id' => $p->id, 'label' => $p->name, 'stock' => $p->stock_qty];
            });

        $waiting = Redemption::where('shop_id', $shop->id)->where('status', 'pending')->where('expires_at', '>', now())->count();
        if ($waiting > 0) {
            $items[] = ['kind' => 'rewards_waiting', 'count' => $waiting];
        }

        return $items;
    }
}
