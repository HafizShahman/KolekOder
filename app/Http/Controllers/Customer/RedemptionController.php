<?php

namespace App\Http\Controllers\Customer;

use App\Domain\Loyalty\RedemptionException;
use App\Domain\Loyalty\RedemptionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreRedemptionRequest;
use App\Http\Resources\RedemptionResource;
use App\Models\Redemption;
use App\Models\Shop;
use Illuminate\Http\Request;

class RedemptionController extends Controller
{
    public function __construct(private RedemptionService $redemptions) {}

    /**
     * List all redemptions for the authenticated customer across all shops.
     */
    public function apiIndex(Request $request)
    {
        return response()->json([
            'redemptions' => RedemptionResource::collection($this->redemptions->forUser($request->user())),
        ]);
    }

    /** Codes still waiting to be used, so the customer can show one again. */
    public function apiActive(Request $request)
    {
        return response()->json([
            'redemptions' => RedemptionResource::collection($this->redemptions->activeForUser($request->user())),
        ]);
    }

    /** Cancel a code the customer no longer wants to use. */
    public function apiCancel(Redemption $redemption)
    {
        $this->authorize('cancel', $redemption);
        $redemption = $this->redemptions->cancel($redemption);

        return response()->json(['message' => 'Code cancelled.', 'redemption' => new RedemptionResource($redemption)]);
    }

    /**
     * Generate a redemption code for a specific shop.
     * Requires the customer to have enough points at that shop.
     */
    public function apiCreate(StoreRedemptionRequest $request)
    {
        $shop = Shop::findOrFail($request->validated('shop_id'));

        try {
            $redemption = $this->redemptions->issue($request->user(), $shop);
        } catch (RedemptionException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Redemption code generated! Show this to the barista.',
            'redemption' => new RedemptionResource($redemption->load('shop')),
            'code' => $redemption->redemption_code,
            'expires_at' => $redemption->expires_at->toISOString(),
            'reward' => $shop->redemption_reward,
        ]);
    }
}
