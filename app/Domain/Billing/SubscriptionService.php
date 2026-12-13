<?php

namespace App\Domain\Billing;

use App\Models\Shop;
use App\Models\ShopSubscription;
use Illuminate\Database\Eloquent\Collection;

/**
 * A tenant's SaaS subscription payments, recorded by the system owner.
 */
class SubscriptionService
{
    /**
     * @param  array{amount: numeric, payment_date: string, valid_until: string, notes?: string|null}  $data
     */
    public function record(Shop $shop, array $data): ShopSubscription
    {
        return $shop->subscriptions()->create([
            'amount' => $data['amount'],
            'payment_date' => $data['payment_date'],
            'valid_until' => $data['valid_until'],
            'status' => 'active',
            'notes' => $data['notes'] ?? null,
        ]);
    }

    /** Payments for the shop, latest payment first. */
    public function history(Shop $shop): Collection
    {
        return $shop->subscriptions()->orderBy('payment_date', 'desc')->get();
    }
}
