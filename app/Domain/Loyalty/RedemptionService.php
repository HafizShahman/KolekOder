<?php

namespace App\Domain\Loyalty;

use App\Events\RedemptionUsed;
use App\Models\Customer;
use App\Models\Redemption;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turning stamps into a reward: the customer gets a short one-time code,
 * the shop verifies it and applies it, which spends the stamps.
 */
class RedemptionService
{
    public const CODE_LIFETIME_MINUTES = 30;

    /**
     * Issue a fresh code for the user's stamps at this shop. Any earlier
     * pending code for the same shop is expired first.
     *
     * @throws RedemptionException when the shop has no reward or the customer lacks stamps
     */
    public function issue(User $user, Shop $shop): Redemption
    {
        if (! $shop->redemption_threshold) {
            throw new RedemptionException('This shop has not enabled point redemption.');
        }

        $customer = Customer::where('user_id', $user->id)->where('shop_id', $shop->id)->first();

        if (! $customer) {
            throw new RedemptionException('You have no loyalty record at this shop.');
        }

        if ($customer->collect_points < $shop->redemption_threshold) {
            throw new RedemptionException(
                "You need {$shop->redemption_threshold} points to redeem. You have {$customer->collect_points}."
            );
        }

        return DB::transaction(function () use ($customer, $shop) {
            Redemption::where('customer_id', $customer->id)
                ->where('shop_id', $shop->id)
                ->where('status', 'pending')
                ->update(['status' => 'expired']);

            return Redemption::create([
                'customer_id' => $customer->id,
                'shop_id' => $shop->id,
                'points_used' => $shop->redemption_threshold,
                'redemption_code' => $this->uniqueCode(),
                'status' => 'pending',
                'expires_at' => now()->addMinutes(self::CODE_LIFETIME_MINUTES),
            ]);
        });
    }

    /** A pending, unexpired code at this shop, or null. Case and spaces are ignored. */
    public function findUsable(Shop $shop, string $code): ?Redemption
    {
        return Redemption::with('customer')
            ->where('shop_id', $shop->id)
            ->where('redemption_code', strtoupper(trim($code)))
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->first();
    }

    /** Mark the code used and spend the customer's stamps (never below zero). */
    public function apply(Redemption $redemption, ?int $orderId = null, ?User $actor = null): Redemption
    {
        DB::transaction(function () use ($redemption, $orderId, $actor) {
            $redemption->update(['status' => 'used', 'order_id' => $orderId, 'applied_by' => $actor?->id]);

            $customer = $redemption->customer;
            $customer->update(['collect_points' => max(0, $customer->collect_points - $redemption->points_used)]);
        });

        $redemption = $redemption->fresh(['customer']);

        // Only customers with an account can be listening.
        if ($redemption->customer->user_id) {
            broadcast(new RedemptionUsed($redemption));
        }

        return $redemption;
    }

    /** Withdraw a pending code (no stamps were spent yet). Used codes stay used. */
    public function cancel(Redemption $redemption): Redemption
    {
        if ($redemption->status === 'pending') {
            $redemption->update(['status' => 'expired']);
        }

        return $redemption->refresh();
    }

    /** The user's codes that are still waiting to be used, one per shop at most ("View code"). */
    public function activeForUser(User $user): Collection
    {
        return Redemption::with('shop')
            ->whereIn('customer_id', Customer::where('user_id', $user->id)->pluck('id'))
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->latest()
            ->get();
    }

    /** Every redemption across the user's shops, newest first. */
    public function forUser(User $user): Collection
    {
        return Redemption::with(['shop', 'order'])
            ->whereIn('customer_id', Customer::where('user_id', $user->id)->pluck('id'))
            ->latest()
            ->get();
    }

    private function uniqueCode(): string
    {
        do {
            $code = strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        } while (Redemption::where('redemption_code', $code)->exists());

        return $code;
    }
}
