<?php

namespace App\Http\Controllers\Customer;

use App\Domain\Orders\OrderService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\ClaimGuestOrderRequest;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\OrderResource;

class GuestClaimController extends Controller
{
    /**
     * Link a previously placed guest order to the authenticated user's account.
     * Awards points if the order was already completed.
     */
    public function apiClaim(ClaimGuestOrderRequest $request, OrderService $orders)
    {
        $claim = $orders->claimGuestOrder(
            $request->user(),
            (int) $request->validated('order_id'),
            $request->validated('tracking_token'),
        );

        if (! $claim) {
            return response()->json([
                'message' => 'Order not found, already claimed, or claim window has expired (48 hours).',
            ], 404);
        }

        $stamps = $claim['stamps'];

        return response()->json([
            'message' => $stamps > 0
                ? "Order claimed! {$stamps} point(s) awarded."
                : 'Order claimed! Points will be awarded when your order is completed.',
            'customer' => new CustomerResource($claim['customer']),
            'order' => new OrderResource($claim['order']),
            'points_awarded' => $stamps,
        ]);
    }
}
