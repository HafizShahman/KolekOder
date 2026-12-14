<?php

namespace App\Domain\Analytics;

use App\Domain\Billing\PlanLimits;
use App\Models\Order;
use App\Models\Redemption;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Shop › Insights: revenue, orders, average order, paid online and rewards
 * for today / 30 days / 12 months against the period before, the revenue
 * curve, best sellers and busiest hours. Completed orders only, by the
 * shop's business date.
 */
class SalesInsights
{
    public const RANGES = ['today', '30d', '12m'];

    public function __construct(private PlanLimits $limits) {}

    /** "Basic" insights (Solo, Starter): today and 30 days, no busiest hours. */
    public function full(Shop $shop): bool
    {
        return ($this->limits->for($shop)['insights'] ?? 'basic') === 'full';
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} current from, to; previous from, to (business dates) */
    public function bounds(Shop $shop, string $range): array
    {
        $today = CarbonImmutable::parse($shop->getBusinessDate());

        return match ($range) {
            'today' => [$today->toDateString(), $today->toDateString(), $today->subDay()->toDateString(), $today->subDay()->toDateString()],
            '12m' => [$today->subMonthsNoOverflow(12)->addDay()->toDateString(), $today->toDateString(), $today->subMonthsNoOverflow(24)->addDay()->toDateString(), $today->subMonthsNoOverflow(12)->toDateString()],
            default => [$today->subDays(29)->toDateString(), $today->toDateString(), $today->subDays(59)->toDateString(), $today->subDays(30)->toDateString()],
        };
    }

    public function report(Shop $shop, string $range): array
    {
        [$from, $to, $prevFrom, $prevTo] = $this->bounds($shop, $range);
        $full = $this->full($shop);

        $now = $this->totals($shop, $from, $to);
        $before = $this->totals($shop, $prevFrom, $prevTo);

        return [
            'range' => $range,
            'from' => $from,
            'to' => $to,
            'insights' => $full ? 'full' : 'basic',
            'kpis' => [
                'revenue' => ['value' => $now['revenue'], 'previous' => $before['revenue']],
                'orders' => ['value' => $now['orders'], 'previous' => $before['orders']],
                'average_order' => ['value' => $now['aov'], 'previous' => $before['aov']],
                'paid_online' => ['share' => $now['online_share'], 'fpx' => $now['fpx_share'], 'duitnow_qr' => $now['duitnow_share']],
                'rewards_redeemed' => ['value' => $this->redemptions($shop, $from, $to), 'previous' => $this->redemptions($shop, $prevFrom, $prevTo)],
            ],
            'series' => [
                'current' => $this->series($shop, $range, $from, $to),
                'previous' => $this->series($shop, $range, $prevFrom, $prevTo),
            ],
            'best_sellers' => $this->bestSellers($shop, $from, $to, $now['revenue']),
            'busiest' => $full ? $this->busiest($shop, $from, $to) : null,
        ];
    }

    private function completed(Shop $shop, string $from, string $to): Builder
    {
        return Order::where('shop_id', $shop->id)->where('status', 'completed')->whereBetween('business_date', [$from, $to]);
    }

    private function totals(Shop $shop, string $from, string $to): array
    {
        $row = $this->completed($shop, $from, $to)->selectRaw('COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as revenue')->toBase()->first();

        $orders = (int) $row->orders;
        $revenue = round((float) $row->revenue, 2);
        // Online = paid through Billplz; DuitNow at the counter is not counted.
        $online = $this->completed($shop, $from, $to)
            ->whereIn('id', DB::table('payments')->where('status', 'paid')->whereNotNull('order_id')->select('order_id'));
        $fpx = (clone $online)->where('payment_method', 'fpx')->count();
        $duitnow = (clone $online)->where('payment_method', 'duitnow_qr')->count();
        $share = fn (int $n) => $orders ? round($n / $orders * 100) : 0;

        return [
            'orders' => $orders,
            'revenue' => $revenue,
            'aov' => $orders ? round($revenue / $orders, 2) : 0.0,
            'online_share' => $share($fpx + $duitnow),
            'fpx_share' => $share($fpx),
            'duitnow_share' => $share($duitnow),
        ];
    }

    private function redemptions(Shop $shop, string $from, string $to): int
    {
        return Redemption::where('shop_id', $shop->id)->where('status', 'completed')
            ->whereBetween('updated_at', [CarbonImmutable::parse($from)->startOfDay(), CarbonImmutable::parse($to)->endOfDay()])
            ->count();
    }

    /**
     * Revenue per hour (today), per day (30 days) or per month (12 months),
     * every bucket present.
     *
     * @return list<array{label: string, revenue: float, orders: int}>
     */
    private function series(Shop $shop, string $range, string $from, string $to): array
    {
        if ($range === 'today') {
            $buckets = array_fill(0, 24, ['revenue' => 0.0, 'orders' => 0]);
            foreach ($this->completed($shop, $from, $to)->toBase()->get(['created_at', 'total_amount']) as $o) {
                $h = (int) CarbonImmutable::parse($o->created_at)->format('G');
                $buckets[$h]['revenue'] += (float) $o->total_amount;
                $buckets[$h]['orders']++;
            }

            return array_map(fn ($h, $b) => ['label' => sprintf('%02d:00', $h), 'revenue' => round($b['revenue'], 2), 'orders' => $b['orders']], array_keys($buckets), $buckets);
        }

        $days = $this->completed($shop, $from, $to)
            ->selectRaw('business_date as d, SUM(total_amount) as revenue, COUNT(*) as orders')
            ->groupBy('business_date')->toBase()->get()
            ->mapWithKeys(fn ($r) => [substr((string) $r->d, 0, 10) => [(float) $r->revenue, (int) $r->orders]]);

        $out = [];
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        if ($range === '12m') {
            for ($m = $start->startOfMonth(); $m->lte($end); $m = $m->addMonthNoOverflow()) {
                $key = $m->format('Y-m');
                $sum = $days->filter(fn ($v, $d) => str_starts_with($d, $key));
                $out[] = ['label' => $key, 'revenue' => round($sum->sum(fn ($v) => $v[0]), 2), 'orders' => $sum->sum(fn ($v) => $v[1])];
            }

            return $out;
        }
        for ($d = $start; $d->lte($end); $d = $d->addDay()) {
            [$rev, $n] = $days[$d->toDateString()] ?? [0.0, 0];
            $out[] = ['label' => $d->toDateString(), 'revenue' => round($rev, 2), 'orders' => $n];
        }

        return $out;
    }

    private function bestSellers(Shop $shop, string $from, string $to, float $revenue): array
    {
        return DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->where('orders.shop_id', $shop->id)->where('orders.status', 'completed')
            ->whereBetween('orders.business_date', [$from, $to])
            ->selectRaw('products.id, products.name, SUM(order_items.quantity) as sold, SUM(order_items.subtotal) as revenue')
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('sold')->limit(10)->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'sold' => (int) $r->sold,
                'revenue' => round((float) $r->revenue, 2),
                'share' => $revenue > 0 ? round((float) $r->revenue / $revenue * 100, 1) : 0,
            ])->all();
    }

    /**
     * Average orders per hour for each weekday (Mon first) and the peak.
     *
     * @return array{grid: list<list<float>>, peak: ?array{day: int, hour: int, average: float}}
     */
    private function busiest(Shop $shop, string $from, string $to): array
    {
        $counts = array_fill(0, 7, array_fill(0, 24, 0));
        foreach ($this->completed($shop, $from, $to)->toBase()->lazyById(1000, 'id')->map(fn ($o) => $o->created_at) as $at) {
            $t = CarbonImmutable::parse($at);
            $counts[$t->dayOfWeekIso - 1][(int) $t->format('G')]++;
        }

        // How many of each weekday the range holds, to average.
        $weekdays = array_fill(0, 7, 0);
        for ($d = CarbonImmutable::parse($from); $d->lte(CarbonImmutable::parse($to)); $d = $d->addDay()) {
            $weekdays[$d->dayOfWeekIso - 1]++;
        }

        $grid = [];
        $peak = null;
        foreach ($counts as $day => $hours) {
            foreach ($hours as $hour => $n) {
                $avg = $weekdays[$day] ? round($n / $weekdays[$day], 1) : 0.0;
                $grid[$day][$hour] = $avg;
                if ($n && (! $peak || $avg > $peak['average'])) {
                    $peak = ['day' => $day, 'hour' => $hour, 'average' => $avg];
                }
            }
        }

        return ['grid' => $grid, 'peak' => $peak];
    }
}
