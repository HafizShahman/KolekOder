<?php

namespace App\Domain\Loyalty;

use App\Domain\Orders\OrderStatus;
use App\Jobs\SendPromoPush;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Promo;
use App\Models\Redemption;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;

/** Shop › Loyalty & promos: the reward, tiers, promos, vouchers and their numbers. */
class LoyaltySettings
{
    public function stats(Shop $shop): array
    {
        $since = now()->subDays(30);

        $issued = (int) Order::where('shop_id', $shop->id)->where('status', OrderStatus::Completed)
            ->where('created_at', '>=', $since)->whereNotNull('customer_id')
            ->selectRaw('COALESCE(SUM(COALESCE(stamps_awarded, total_cups)), 0) as s')->value('s');

        $redeemed = Redemption::where('shop_id', $shop->id)->where('status', 'used')->where('updated_at', '>=', $since)->count();

        $members = Customer::where('shop_id', $shop->id)->count();
        $newMembers = Customer::where('shop_id', $shop->id)->where('created_at', '>=', $since)->count();

        // Of customers who ordered in the last 30 days, the share with two or more orders.
        $counts = Order::where('shop_id', $shop->id)->whereNotNull('customer_id')->where('created_at', '>=', $since)
            ->where('status', '!=', OrderStatus::Cancelled)->groupBy('customer_id')->select('customer_id', DB::raw('count(*) as n'))->pluck('n');
        $repeat = $counts->count() ? (int) round($counts->filter(fn ($n) => $n >= 2)->count() / $counts->count() * 100) : 0;

        return ['stamps_issued' => $issued, 'redeemed' => $redeemed, 'members' => $members, 'new_members' => $newMembers, 'repeat_rate' => $repeat];
    }

    public function updateReward(Shop $shop, array $data): Shop
    {
        $shop->update([
            'redemption_threshold' => $data['enabled'] ? $data['redemption_threshold'] : null,
            'redemption_reward' => $data['redemption_reward'],
        ]);

        return $shop;
    }

    /** Replace the shop's tiers with the given list. @param list<array> $tiers */
    public function saveTiers(Shop $shop, array $tiers): void
    {
        DB::transaction(function () use ($shop, $tiers) {
            $shop->loyaltyTiers()->delete();
            foreach (array_values($tiers) as $i => $t) {
                $shop->loyaltyTiers()->create([
                    'name' => $t['name'], 'min_stamps' => $t['min_stamps'], 'multiplier' => $t['multiplier'] ?? 1,
                    'perks' => $t['perks'] ?? null, 'sort_order' => $i,
                ]);
            }
        });
    }

    public function savePromo(Shop $shop, array $data, ?Promo $promo = null): Promo
    {
        if (($data['type'] ?? $promo?->type) === 'voucher' && isset($data['code'])) {
            $data['code'] = strtoupper(trim($data['code']));
        }

        if ($promo) {
            $promo->update($data);

            return $promo;
        }

        $promo = $shop->promos()->create($data);

        // A new stamp promo that is on today: tell members who opted in.
        if ($promo->type !== 'voucher' && $promo->stateAt(now()) === 'running') {
            SendPromoPush::dispatch($promo->id)->afterCommit();
        }

        return $promo;
    }
}
