<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Loyalty\PromoEngine;
use App\Domain\Loyalty\RedemptionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\RedemptionCodeRequest;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\RedemptionResource;
use App\Models\Redemption;
use Illuminate\Http\Request;

class RedemptionController extends Controller
{
    public function __construct(private RedemptionService $redemptions) {}

    /**
     * Verify a redemption code entered by the shop.
     * Returns customer info and reward details without consuming the code.
     */
    public function apiVerify(RedemptionCodeRequest $request)
    {
        $shop = $request->user()->shop;
        $redemption = $this->redemptions->findUsable($shop, $request->validated('code'));

        if (! $redemption) {
            return response()->json(['message' => 'Invalid or expired redemption code.'], 404);
        }

        return response()->json([
            'valid' => true,
            'redemption' => new RedemptionResource($redemption),
            'customer' => new CustomerResource($redemption->customer),
            'reward' => $shop->redemption_reward,
            'points_used' => $redemption->points_used,
            'balance_after' => max(0, $redemption->customer->collect_points - $redemption->points_used),
            'tier' => app(PromoEngine::class)->tierFor($redemption->customer)?->name,
            'expires_in' => max(0, now()->diffInSeconds($redemption->expires_at, false)),
        ]);
    }

    /**
     * Apply (consume) a redemption code and deduct points from the customer.
     */
    public function apiApply(RedemptionCodeRequest $request)
    {
        $redemption = $this->redemptions->findUsable($request->user()->shop, $request->validated('code'));

        if (! $redemption) {
            return response()->json(['message' => 'Invalid or expired redemption code.'], 404);
        }

        $this->authorize('apply', $redemption);
        $redemption = $this->redemptions->apply($redemption, $request->validated('order_id'), $request->user());

        return response()->json([
            'message' => 'Redemption applied successfully!',
            'redemption' => new RedemptionResource($redemption),
            'remaining_points' => $redemption->customer->collect_points,
        ]);
    }

    /**
     * List recent redemptions for this shop (for shop owner's reference).
     */
    public function apiIndex(Request $request)
    {
        $redemptions = Redemption::with(['customer', 'order', 'applier'])
            ->where('shop_id', $request->user()->shop->id)
            ->latest()
            ->paginate(20);

        return response()->json(['redemptions' => $redemptions->through(fn ($r) => new RedemptionResource($r))]);
    }
}
