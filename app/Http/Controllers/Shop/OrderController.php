<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Orders\OrderQuery;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\ShopClosedException;
use App\Domain\Staff\ShopPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\StoreShopOrderRequest;
use App\Http\Requests\Shop\UpdateOrderStatusRequest;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\OrderResource;
use App\Http\Resources\ProductResource;
use App\Models\Order;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders, private OrderQuery $query) {}

    // ─── Legacy Blade pages (removed in #3) ──────────────────────

    public function apiIndex(Request $request)
    {
        $shop = $request->user()->shop;
        $filters = $request->only('status', 'type', 'from', 'to', 'search');

        return response()->json([
            'orders' => $this->query->activeForShop($shop, $filters)->through(fn ($o) => new OrderResource($o)),
            'stats' => $this->query->activeStats($shop, $filters),
        ]);
    }

    /** Shop › Order display (KDS). */
    public function board(Request $request)
    {
        $shop = $request->user()->shop;

        return response()->json([
            'orders' => OrderResource::collection($this->query->board($shop)),
            'avg_prep_seconds' => $this->query->averagePrepSeconds($shop),
        ]);
    }

    public function apiCreate(Request $request)
    {
        $options = $this->query->counterOptions($request->user()->shop);

        return response()->json([
            'products' => ProductResource::collection($options['products']),
            'customers' => CustomerResource::collection($options['customers']),
        ]);
    }

    public function apiStore(StoreShopOrderRequest $request)
    {
        try {
            $order = $this->orders->placeShopOrder($request->user()->shop, $request->validated(), $request->user());
        } catch (ShopClosedException) {
            return response()->json([
                'message' => 'Your shop is closed right now, so orders can\'t be taken. Change your opening hours in Settings to open the shop.',
            ], 422);
        }

        return response()->json([
            'message' => 'Order created successfully!',
            'order' => new OrderResource($order->load(['customer', 'items.product'])),
        ], 201);
    }

    public function apiShow(Order $order)
    {
        $this->authorize('view', $order);

        return response()->json([
            'order' => new OrderResource($order->load(['customer', 'items.product', 'table', 'handler'])),
        ]);
    }

    public function apiUpdateStatus(UpdateOrderStatusRequest $request, Order $order)
    {
        // Cancelling an order that was paid for or completed needs cancel_orders.
        if ($request->validated('status') === OrderStatus::Cancelled->value
            && ($order->status === OrderStatus::Completed || $order->payment_status === 'paid')
            && ! $request->user()->canInShop(ShopPermission::CancelOrders)) {
            abort(403, 'Your role cannot cancel a paid or completed order.');
        }

        $order = $this->orders->changeStatus($order, $request->validated('status'), $request->user());

        return response()->json([
            'message' => "Order {$order->order_number} status updated successfully",
            'order' => new OrderResource($order),
        ]);
    }

    public function apiArchive(Request $request)
    {
        $count = $this->orders->archiveFinished($request->user()->shop);

        return response()->json(['message' => "{$count} order(s) archived successfully!"]);
    }

    public function apiArchivedIndex(Request $request)
    {
        return response()->json([
            'history' => $this->query->archivedDays($request->user()->shop, $request->only('from', 'to')),
        ]);
    }

    public function apiArchivedDayDetail(Request $request, string $date)
    {
        $orders = $this->query->archivedDay($request->user()->shop, $date);

        return response()->json([
            'date' => $date,
            'stats' => [
                'total_amount' => $orders->sum('total_amount'),
                'total_cups' => $orders->sum('total_cups'),
                'total_orders' => $orders->count(),
            ],
            'orders' => OrderResource::collection($orders),
        ]);
    }
}
