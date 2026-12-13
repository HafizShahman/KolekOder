<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Loyalty\LoyaltySettings;
use App\Domain\Loyalty\VoucherService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\PromoRequest;
use App\Http\Resources\LoyaltyTierResource;
use App\Http\Resources\PromoResource;
use App\Models\Promo;
use Illuminate\Http\Request;

/** Shop › Loyalty & promos. */
class LoyaltyController extends Controller
{
    public function __construct(private LoyaltySettings $loyalty) {}

    public function show(Request $request)
    {
        $shop = $request->user()->shop;

        return response()->json([
            'reward' => [
                'enabled' => (bool) $shop->redemption_threshold,
                'redemption_threshold' => $shop->redemption_threshold,
                'redemption_reward' => $shop->redemption_reward,
            ],
            'earn' => ['stamps_per_item' => 1],
            'stats' => $this->loyalty->stats($shop),
            'tiers' => LoyaltyTierResource::collection($shop->loyaltyTiers),
            'promos' => PromoResource::collection($shop->promos()->latest()->get()),
        ]);
    }

    public function updateReward(Request $request)
    {
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'redemption_threshold' => 'required_if:enabled,true|nullable|integer|min:1|max:1000',
            'redemption_reward' => 'required_if:enabled,true|nullable|string|max:120',
        ]);
        $this->loyalty->updateReward($request->user()->shop, $data);

        return response()->json(['message' => 'Reward saved.']);
    }

    public function updateTiers(Request $request)
    {
        $data = $request->validate([
            'tiers' => 'present|array|max:6',
            'tiers.*.name' => 'required|string|max:40|distinct',
            'tiers.*.min_stamps' => 'required|integer|min:0|max:100000|distinct',
            'tiers.*.multiplier' => 'nullable|numeric|min:1|max:5',
            'tiers.*.perks' => 'nullable|string|max:255',
        ]);
        $shop = $request->user()->shop;
        $this->loyalty->saveTiers($shop, $data['tiers']);

        return response()->json(['message' => 'Tiers saved.', 'tiers' => LoyaltyTierResource::collection($shop->loyaltyTiers()->get())]);
    }

    /** Check a voucher code at the counter. */
    public function checkVoucher(Request $request, VoucherService $vouchers)
    {
        $data = $request->validate(['code' => 'required|string|max:40', 'subtotal' => 'required|numeric|min:0']);
        ['voucher' => $voucher, 'discount' => $discount] = $vouchers->quote($request->user()->shop, $data['code'], (float) $data['subtotal']);

        return response()->json(['voucher' => ['code' => $voucher->code, 'name' => $voucher->name, 'discount' => $discount]]);
    }

    public function storePromo(PromoRequest $request)
    {
        $promo = $this->loyalty->savePromo($request->user()->shop, $request->validated());

        return response()->json(['message' => "{$promo->name} added.", 'promo' => new PromoResource($promo)], 201);
    }

    public function updatePromo(PromoRequest $request, Promo $promo)
    {
        abort_unless($promo->shop_id === $request->user()->shop?->id, 404);
        $promo = $this->loyalty->savePromo($request->user()->shop, $request->validated(), $promo);

        return response()->json(['message' => "{$promo->name} saved.", 'promo' => new PromoResource($promo->fresh())]);
    }

    public function destroyPromo(Request $request, Promo $promo)
    {
        abort_unless($promo->shop_id === $request->user()->shop?->id, 404);
        $promo->delete();

        return response()->json(['message' => 'Promo deleted.']);
    }
}
