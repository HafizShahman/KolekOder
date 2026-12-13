<?php

namespace App\Domain\Analytics;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * A signed-in customer's totals across every shop they buy from.
 */
class CustomerReport
{
    /**
     * @return array{stats: array{totalOrders: int, totalSpent: mixed, totalPoints: mixed}, recentOrders: Collection}
     */
    public function overview(User $user): array
    {
        $customerIds = Customer::where('user_id', $user->id)->pluck('id');

        return [
            'stats' => [
                'totalOrders' => Order::whereIn('customer_id', $customerIds)->count(),
                'totalSpent' => Order::whereIn('customer_id', $customerIds)->where('status', 'completed')->sum('total_amount'),
                'totalPoints' => Customer::where('user_id', $user->id)->sum('collect_points'),
            ],
            'recentOrders' => Order::with(['shop', 'items.product'])
                ->whereIn('customer_id', $customerIds)
                ->latest()
                ->take(5)
                ->get(),
        ];
    }

    /**
     * Every loyalty card the customer has, fullest first. Cards at 0 stamps
     * are included so a customer who just redeemed still sees the shop.
     */
    public function rewards(User $user): Collection
    {
        return Customer::with('shop')
            ->where('user_id', $user->id)
            ->orderByDesc('collect_points')
            ->orderBy('id')
            ->get();
    }
}
