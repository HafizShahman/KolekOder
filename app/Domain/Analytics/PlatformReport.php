<?php

namespace App\Domain\Analytics;

use App\Models\Order;
use App\Models\Shop;
use App\Models\ShopSubscription;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Platform-wide numbers for the system owner, and per-tenant totals.
 */
class PlatformReport
{
    /**
     * @return array{totalIncome: mixed, totalTenants: int, activeTenants: int, inactiveTenants: int,
     *               totalOrders: int, totalCups: mixed, recentShops: Collection}
     */
    public function overview(): array
    {
        return [
            'totalIncome' => ShopSubscription::sum('amount'),
            'totalTenants' => Shop::count(),
            'activeTenants' => Shop::where('is_active', true)->count(),
            'inactiveTenants' => Shop::where('is_active', false)->count(),
            'totalOrders' => Order::count(),
            'totalCups' => Order::where('status', 'completed')->sum('total_cups'),
            'recentShops' => Shop::with('user')->latest()->take(5)->get(),
        ];
    }

    /**
     * @return array{totalOrders: int, totalSales: mixed, totalCups: mixed, products: int, customers: int}
     */
    public function tenantTotals(Shop $shop): array
    {
        $completed = fn () => Order::where('shop_id', $shop->id)->where('status', 'completed');

        return [
            'totalOrders' => Order::where('shop_id', $shop->id)->count(),
            'totalSales' => $completed()->sum('total_amount'),
            'totalCups' => $completed()->sum('total_cups'),
            'products' => $shop->products()->count(),
            'customers' => $shop->customers()->count(),
        ];
    }

    /**
     * Tenants with their order/product/customer counts, newest first.
     *
     * @param  array{status?: string, search?: string}  $filters  status: active|inactive
     */
    public function tenants(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return Shop::with('user')
            ->withCount(['orders', 'products', 'customers'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('is_active', $status === 'active'))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('shop_name', 'like', "%{$s}%")
                ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%"))))
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }
}
