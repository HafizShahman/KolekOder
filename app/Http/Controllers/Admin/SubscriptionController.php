<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\SubscriptionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSubscriptionRequest;
use App\Http\Resources\ShopSubscriptionResource;
use App\Models\Shop;

class SubscriptionController extends Controller
{
    public function __construct(private SubscriptionService $subscriptions)
    {
    }

    public function apiStore(StoreSubscriptionRequest $request, Shop $shop)
    {
        $subscription = $this->subscriptions->record($shop, $request->validated());

        return response()->json([
            'message' => 'Subscription recorded successfully',
            'subscription' => new ShopSubscriptionResource($subscription),
        ]);
    }

    public function apiIndex(Shop $shop)
    {
        return response()->json([
            'subscriptions' => ShopSubscriptionResource::collection($this->subscriptions->history($shop)),
        ]);
    }
}
