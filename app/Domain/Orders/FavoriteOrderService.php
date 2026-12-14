<?php

namespace App\Domain\Orders;

use App\Models\Customer;
use App\Models\FavoriteOrder;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Customers saving past orders as favourites to reorder later.
 */
class FavoriteOrderService
{
    public function forUser(User $user): Collection
    {
        return FavoriteOrder::whereIn('customer_id', $this->customerIds($user))->latest()->get();
    }

    /**
     * Save a snapshot of one of the user's orders, so the favourite stays
     * reorderable even if the original order is archived or changed.
     *
     * @return FavoriteOrder|null null when the order is not the user's
     */
    public function save(User $user, int $orderId, ?string $name): ?FavoriteOrder
    {
        $order = Order::with('items.product')
            ->where('id', $orderId)
            ->whereIn('customer_id', $this->customerIds($user))
            ->first();

        if (! $order) {
            return null;
        }

        return FavoriteOrder::create([
            'customer_id' => $order->customer_id,
            'name' => $name ?: ('Order #'.$order->order_number),
            'order_data' => $order->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'product_name' => $item->product?->name,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'variant' => $item->variant,
                'addons' => $item->addons,
            ])->all(),
        ]);
    }

    public function belongsTo(User $user, FavoriteOrder $favorite): bool
    {
        return $this->customerIds($user)->contains($favorite->customer_id);
    }

    public function hasCustomerProfile(User $user): bool
    {
        return $this->customerIds($user)->isNotEmpty();
    }

    private function customerIds(User $user): \Illuminate\Support\Collection
    {
        return Customer::where('user_id', $user->id)->pluck('id');
    }
}
