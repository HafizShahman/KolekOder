<?php

namespace App\Domain\Analytics;

use App\Models\Order;
use App\Models\Shop;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A shop's sales dashboard for one period (daily, weekly, monthly, yearly).
 *
 * "daily" means the shop's current business day, which can run past
 * midnight; the other periods use calendar ranges of business dates.
 */
class ShopReport
{
    public const PERIODS = ['daily', 'weekly', 'monthly', 'yearly'];

    /**
     * @return array{period: string, current_business_date: ?string, totalCups: mixed, totalOrders: int,
     *               totalSales: mixed, topProducts: Collection, maxSold: mixed,
     *               topCustomers: Collection, recentOrders: \Illuminate\Database\Eloquent\Collection,
     *               pendingOrders: int}
     */
    public function forPeriod(Shop $shop, string $period, ?Carbon $now = null): array
    {
        $now ??= now();
        [$businessDate, $startDate, $endDate] = $this->range($shop, $period, $now);

        $scope = function (Builder|QueryBuilder $query, string $prefix = '') use ($businessDate, $startDate, $endDate) {
            if ($businessDate) {
                return $query->where("{$prefix}business_date", $businessDate);
            }
            if ($startDate && $endDate) {
                return $query->whereBetween("{$prefix}business_date", [$startDate, $endDate]);
            }

            return $query->where("{$prefix}is_archived", 0);
        };

        $completed = fn () => $scope(Order::where('shop_id', $shop->id)->where('status', 'completed'));

        $topProducts = $scope(
            DB::table('order_items')
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
                ->join('products', 'order_items.product_id', '=', 'products.id')
                ->where('orders.shop_id', $shop->id)
                ->where('orders.status', 'completed'),
            'orders.'
        )
            ->select(
                'products.name',
                'products.price',
                DB::raw('SUM(order_items.quantity) as total_sold'),
                DB::raw('SUM(order_items.subtotal) as total_revenue')
            )
            ->groupBy('products.id', 'products.name', 'products.price')
            ->orderByDesc('total_sold')
            ->limit(10)
            ->get();

        $topCustomers = $scope(
            DB::table('orders')
                ->join('customers', 'orders.customer_id', '=', 'customers.id')
                ->where('orders.shop_id', $shop->id)
                ->where('orders.status', 'completed'),
            'orders.'
        )
            ->select(
                'customers.name',
                'customers.phone',
                DB::raw('COUNT(orders.id) as order_count'),
                DB::raw('SUM(orders.total_amount) as total_spent'),
                DB::raw('SUM(orders.total_cups) as total_cups_bought')
            )
            ->groupBy('customers.id', 'customers.name', 'customers.phone')
            ->orderByDesc('total_spent')
            ->limit(10)
            ->get();

        return [
            'period' => $period,
            'current_business_date' => $businessDate,
            'totalCups' => $completed()->sum('total_cups'),
            'totalOrders' => $completed()->count(),
            'totalSales' => $completed()->sum('total_amount'),
            'topProducts' => $topProducts,
            'maxSold' => $topProducts->max('total_sold') ?: 1,
            'topCustomers' => $topCustomers,
            'recentOrders' => Order::with(['customer', 'items.product'])
                ->where('shop_id', $shop->id)
                ->latest()
                ->take(5)
                ->get(),
            'pendingOrders' => Order::where('shop_id', $shop->id)->where('status', 'pending')->count(),
        ];
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string} [business date, start date, end date] */
    private function range(Shop $shop, string $period, Carbon $now): array
    {
        return match ($period) {
            'weekly' => [null, $now->copy()->startOfWeek(Carbon::MONDAY)->toDateString(), $now->copy()->endOfWeek(Carbon::SUNDAY)->toDateString()],
            'monthly' => [null, $now->copy()->startOfMonth()->toDateString(), $now->copy()->endOfMonth()->toDateString()],
            'yearly' => [null, $now->copy()->startOfYear()->toDateString(), $now->copy()->endOfYear()->toDateString()],
            default => [$shop->getBusinessDate($now), null, null],
        };
    }
}
