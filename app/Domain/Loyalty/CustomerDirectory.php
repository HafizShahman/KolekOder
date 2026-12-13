<?php

namespace App\Domain\Loyalty;

use App\Domain\Audit\Audit;
use App\Domain\Orders\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Shop;
use App\Models\StampAdjustment;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A shop's customer list: order counts, spend and each customer's favourite item.
 */
class CustomerDirectory
{
    /** Visit filters: seen in the last N days, or not seen for 30+ days. */
    public const VISITED = ['7d' => 7, '30d' => 30, '90d' => 90];

    public const LAPSED = 'lapsed';

    public function search(Shop $shop, ?string $search, int $perPage = 15, ?string $visited = null): LengthAwarePaginator
    {
        return $this->query($shop, $search, $visited)
            ->latest()
            ->paginate($perPage);
    }

    /**
     * Customers with orders_count, visits (completed orders), total_spent
     * and last_visit_at, filtered by name/phone and visit recency.
     */
    public function query(Shop $shop, ?string $search = null, ?string $visited = null): Builder
    {
        $completed = fn ($q) => $q->where('status', OrderStatus::Completed->value);

        return Customer::where('shop_id', $shop->id)
            ->withCount('orders')
            ->withCount(['orders as visits' => $completed])
            ->withSum(['orders as total_spent' => $completed], 'total_amount')
            ->withMax(['orders as last_visit_at' => $completed], 'created_at')
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->when(isset(self::VISITED[$visited]), fn ($q) => $q->whereHas('orders', fn ($o) => $completed($o)
                ->where('created_at', '>=', now()->subDays(self::VISITED[$visited]))))
            ->when($visited === self::LAPSED, fn ($q) => $q->whereDoesntHave('orders', fn ($o) => $completed($o)
                ->where('created_at', '>=', now()->subDays(30))));
    }

    /**
     * Header line for the list: members, and the share of this month's
     * visitors who had been before ("61% came back this month").
     *
     * @return array{members: int, active_this_month: int, returning_rate: int|null}
     */
    public function summary(Shop $shop): array
    {
        $monthStart = now()->startOfMonth();
        $completed = Order::where('shop_id', $shop->id)->where('status', OrderStatus::Completed->value)->whereNotNull('customer_id');

        $active = (clone $completed)->where('created_at', '>=', $monthStart)->distinct()->pluck('customer_id');
        $returning = $active->isEmpty() ? 0 : (clone $completed)->where('created_at', '<', $monthStart)
            ->whereIn('customer_id', $active)->distinct()->count('customer_id');

        return [
            'members' => Customer::where('shop_id', $shop->id)->count(),
            'active_this_month' => $active->count(),
            'returning_rate' => $active->isEmpty() ? null : (int) round($returning / $active->count() * 100),
        ];
    }

    /** One customer with visits, spend, last visit and favourite item. */
    public function detail(Customer $customer): Customer
    {
        $found = $this->query($customer->shop)->whereKey($customer->id)->firstOrFail();
        $found->setAttribute('favourite_item', $this->favouriteItems($customer->shop, [$customer->id])->get($customer->id));

        return $found;
    }

    /**
     * Stamp history, newest first: earned on completed orders, spent on
     * rewards, and changed by hand.
     *
     * @return list<array{type: string, amount: int, at: string, label: string, detail: string|null, order_id?: int}>
     */
    public function history(Customer $customer, int $limit = 50): array
    {
        $orders = $customer->orders()->where('status', OrderStatus::Completed->value)
            ->latest()->limit($limit)->get(['id', 'order_number', 'total_cups', 'stamps_awarded', 'promos_applied', 'total_amount', 'created_at'])
            ->map(fn ($o) => [
                'type' => 'order', 'amount' => $o->stamps_awarded ?? (int) $o->total_cups, 'promos' => $o->promos_applied ?? [], 'at' => $o->created_at->toIso8601String(),
                'label' => 'Order #'.Str::afterLast($o->order_number, '-'), 'detail' => 'RM '.number_format((float) $o->total_amount, 2), 'order_id' => $o->id,
            ]);

        $rewards = $customer->redemptions()->where('status', 'used')->latest('updated_at')->limit($limit)->get()
            ->map(fn ($r) => [
                'type' => 'reward', 'amount' => -(int) $r->points_used, 'at' => $r->updated_at->toIso8601String(),
                'label' => 'Redeemed: '.($customer->shop->redemption_reward ?: 'reward'), 'detail' => 'code '.$r->redemption_code,
            ]);

        $adjustments = $customer->stampAdjustments()->with('user:id,name')->latest()->limit($limit)->get()
            ->map(fn ($a) => [
                'type' => 'adjustment', 'amount' => $a->amount, 'at' => $a->created_at->toIso8601String(),
                'label' => $a->reason, 'detail' => $a->user ? 'by '.$a->user->name : null,
            ]);

        return $orders->concat($rewards)->concat($adjustments)
            ->sortByDesc('at')->take($limit)->values()->all();
    }

    /** Add or remove stamps by hand. The balance never goes below zero. */
    public function adjust(Customer $customer, int $amount, string $reason, ?User $actor): Customer
    {
        if ($amount === 0) {
            throw ValidationException::withMessages(['amount' => 'Enter how many stamps to add or remove.']);
        }

        return DB::transaction(function () use ($customer, $amount, $reason, $actor) {
            $locked = Customer::lockForUpdate()->findOrFail($customer->id);
            if ($locked->collect_points + $amount < 0) {
                throw ValidationException::withMessages(['amount' => "{$locked->name} only has {$locked->collect_points} stamps."]);
            }

            StampAdjustment::create([
                'shop_id' => $locked->shop_id, 'customer_id' => $locked->id, 'user_id' => $actor?->id,
                'amount' => $amount, 'reason' => $reason,
            ]);
            $locked->increment('collect_points', $amount);
            app(Audit::class)->record('adjusted stamps', sprintf('%s: %+d stamps · %s', $locked->name, $amount, $reason), $locked->shop_id, $locked, actor: $actor);

            return $locked->fresh();
        });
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
