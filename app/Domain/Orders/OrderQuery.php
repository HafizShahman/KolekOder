<?php

namespace App\Domain\Orders;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-side order queries for the shop and customer screens.
 */
class OrderQuery
{
    /**
     * The shop's live (unarchived) orders, newest first.
     *
     * @param  array{status?: string, type?: string, from?: string, to?: string, search?: string}  $filters
     */
    public function activeForShop(Shop $shop, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = Order::with(['customer', 'items.product', 'table', 'handler'])
            ->where('shop_id', $shop->id)
            ->where('is_archived', false)
            ->where('payment_status', '!=', 'awaiting') // online orders show once paid
            ->latest();

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        $this->applyCreatedRange($query, $filters);

        if (! empty($filters['search'])) {
            $s = $filters['search'];
            // Order number, customer name or phone, or the name/phone on a QR order's note.
            $query->where(fn ($q) => $q->where('order_number', 'like', "%{$s}%")
                ->orWhere('notes', 'like', "%{$s}%")
                ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")));
        }

        return $query->paginate($perPage);
    }

    /**
     * The order display: every unarchived order still in play (new,
     * preparing, ready), oldest first, with items, products and table.
     */
    public function board(Shop $shop): \Illuminate\Support\Collection
    {
        return Order::with(['customer', 'items.product', 'table'])
            ->where('shop_id', $shop->id)
            ->where('is_archived', false)
            ->where('payment_status', '!=', 'awaiting')
            ->whereIn('status', [OrderStatus::Pending->value, OrderStatus::Preparing->value, OrderStatus::Ready->value])
            ->orderByRaw('coalesce(pickup_at, created_at)')
            ->limit(200)
            ->get();
    }

    /**
     * Average seconds from start to ready for today's orders, or null.
     * An order that went straight from New to Ready (no Preparing step)
     * counts from when it was placed.
     */
    public function averagePrepSeconds(Shop $shop): ?int
    {
        $times = Order::where('shop_id', $shop->id)
            ->whereNotNull('ready_at')
            ->where('ready_at', '>=', now()->startOfDay())
            ->get(['created_at', 'preparing_at', 'ready_at'])
            ->map(fn (Order $o) => ($o->preparing_at ?? $o->created_at)->diffInSeconds($o->ready_at));

        return $times->isEmpty() ? null : (int) round($times->avg());
    }

    /**
     * Status counts for the same unarchived set (date range only).
     *
     * @return array{total: int, pending: int, preparing: int, ready: int, completed: int}
     */
    public function activeStats(Shop $shop, array $filters): array
    {
        $base = Order::where('shop_id', $shop->id)->where('is_archived', false)->where('payment_status', '!=', 'awaiting');
        $this->applyCreatedRange($base, $filters);

        return [
            'total' => (clone $base)->count(),
            'pending' => (clone $base)->where('status', 'pending')->count(),
            'preparing' => (clone $base)->where('status', 'preparing')->count(),
            'ready' => (clone $base)->where('status', 'ready')->count(),
            'completed' => (clone $base)->where('status', 'completed')->count(),
        ];
    }

    /** Archived orders summarised per business day, newest first. */
    public function archivedDays(Shop $shop, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = Order::where('shop_id', $shop->id)
            ->where('is_archived', true)
            ->select(
                'business_date',
                DB::raw('COUNT(*) as total_orders'),
                DB::raw('SUM(total_amount) as total_amount'),
                DB::raw('SUM(total_cups) as total_cups')
            )
            ->groupBy('business_date')
            ->orderByDesc('business_date');

        if (! empty($filters['from'])) {
            $query->whereDate('business_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('business_date', '<=', $filters['to']);
        }

        return $query->paginate($perPage);
    }

    /** Archived orders for one business day. */
    public function archivedDay(Shop $shop, string $date): Collection
    {
        return Order::with(['customer', 'items.product', 'table', 'handler'])
            ->where('shop_id', $shop->id)
            ->where('is_archived', true)
            ->whereDate('business_date', $date)
            ->latest()
            ->get();
    }

    /**
     * What the counter needs to key in an order.
     *
     * @return array{products: Collection, customers: Collection}
     */
    public function counterOptions(Shop $shop): array
    {
        return [
            'products' => Product::with(['variants', 'addons'])
                ->where('shop_id', $shop->id)
                ->where('is_available', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            'customers' => Customer::where('shop_id', $shop->id)->orderBy('name')->get(),
        ];
    }

    /** All orders placed by a signed-in customer, across shops. */
    public function forCustomerUser(User $user, ?string $status, int $perPage = 15): LengthAwarePaginator
    {
        return Order::with(['shop', 'items.product'])
            ->whereIn('customer_id', $this->customerIds($user))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate($perPage);
    }

    /** @return \Illuminate\Support\Collection<int, int> */
    public function customerIds(User $user): \Illuminate\Support\Collection
    {
        return Customer::where('user_id', $user->id)->pluck('id');
    }

    private function applyCreatedRange(Builder $query, array $filters): void
    {
        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }
    }
}
