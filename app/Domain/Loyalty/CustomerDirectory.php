<?php

namespace App\Domain\Loyalty;

use App\Models\Customer;
use App\Models\Shop;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A shop's customer list: order counts, spend and each customer's favourite item.
 */
class CustomerDirectory
{
    public function search(Shop $shop, ?string $search, int $perPage = 15): LengthAwarePaginator
    {
        return Customer::where('shop_id', $shop->id)
            ->withCount('orders')
            ->withSum(['orders as total_spent' => fn ($q) => $q->where('status', 'completed')], 'total_amount')
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->latest()
            ->paginate($perPage);
    }

    /**
     * The most-bought product name per customer (completed orders only).
     *
     * @param  iterable<int>  $customerIds
     * @return Collection<int, string> customer id => product name
     */
    public function favouriteItems(Shop $shop, iterable $customerIds): Collection
    {
        return DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->whereIn('orders.customer_id', collect($customerIds))
            ->where('orders.status', 'completed')
            ->where('orders.shop_id', $shop->id)
            ->select('orders.customer_id', 'products.name as item_name', DB::raw('SUM(order_items.quantity) as total_qty'))
            ->groupBy('orders.customer_id', 'products.id', 'products.name')
            ->orderByDesc('total_qty')
            ->get()
            ->groupBy('customer_id')
            ->map(fn ($items) => $items->first()->item_name);
    }

    /** @param  array{name: string, phone?: string|null, notes?: string|null}  $data */
    public function add(Shop $shop, array $data): Customer
    {
        return Customer::create(['shop_id' => $shop->id] + Arr::only($data, ['name', 'phone', 'notes']));
    }
}
