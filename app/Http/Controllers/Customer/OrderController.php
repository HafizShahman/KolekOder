<?php

namespace App\Http\Controllers\Customer;

use App\Domain\Orders\OrderQuery;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function apiIndex(Request $request, OrderQuery $query)
    {
        $orders = $query->forCustomerUser($request->user(), $request->input('status') ?: null);

        return response()->json([
            'orders' => $orders->through(fn ($o) => new OrderResource($o)),
        ]);
    }

    public function apiShow(Order $order)
    {
        $this->authorize('view', $order);

        return response()->json([
            'order' => new OrderResource($order->load(['shop', 'items.product'])),
        ]);
    }
}
