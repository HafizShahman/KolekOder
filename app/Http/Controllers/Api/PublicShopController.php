<?php

namespace App\Http\Controllers\Api;

use App\Domain\Loyalty\PromoEngine;
use App\Domain\Loyalty\VoucherService;
use App\Domain\Ordering\PickupSlots;
use App\Domain\Ordering\TableService;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\ShopClosedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StorePublicOrderRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\OrderResource;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Http\Request;

class PublicShopController extends Controller
{
    /**
     * Get basic shop branding info by its initial.
     */
    public function getShop($initial, PromoEngine $engine)
    {
        $shop = Shop::where('initial', $initial)->where('is_active', true)->firstOrFail();

        // Only expose branding/loyalty fields — never internal data like user_id.
        return response()->json([
            'shop' => $shop->only([
                'id', 'shop_name', 'initial', 'shop_logo', 'shop_address',
                'color_setting', 'redemption_threshold', 'redemption_reward', 'is_active',
                'operation_hours', 'day_start_time', 'tables_enabled', 'pickup_scheduling_enabled',
            ]),
            // Stamp promos running today, for the menu banner (vouchers stay private).
            'promos' => $engine->visiblePromos($shop)->map->only(['id', 'name', 'type', 'description', 'multiplier', 'bonus_stamps', 'ends_at'])->values(),
        ]);
    }

    /** Check a voucher code at checkout and say how much it takes off. */
    public function checkVoucher(Request $request, string $initial, VoucherService $vouchers)
    {
        $shop = Shop::where('initial', $initial)->where('is_active', true)->firstOrFail();
        $data = $request->validate(['code' => 'required|string|max:40', 'subtotal' => 'required|numeric|min:0']);
        ['voucher' => $voucher, 'discount' => $discount] = $vouchers->quote($shop, $data['code'], (float) $data['subtotal']);

        return response()->json(['voucher' => ['code' => $voucher->code, 'name' => $voucher->name, 'discount' => $discount]]);
    }

    /** The table a QR code points at (so the menu can say "Table 3"). */
    public function getTable(string $initial, string $token, TableService $tables)
    {
        $shop = Shop::where('initial', $initial)->where('is_active', true)->firstOrFail();
        $table = $tables->resolve($shop, $token);

        return response()->json(['table' => ['label' => $table->label, 'token' => $table->qr_token]]);
    }

    /** Pickup slots for one day (default today) and the days that have any. */
    public function getPickupSlots(Request $request, string $initial, PickupSlots $slots)
    {
        $shop = Shop::where('initial', $initial)->where('is_active', true)->firstOrFail();
        abort_unless($shop->pickup_scheduling_enabled, 404, 'This shop does not take orders for later.');

        $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $date = $request->date('date') ?? now();

        return response()->json([
            'date' => $date->toDateString(),
            'dates' => $slots->dates($shop),
            'slots' => $slots->forDate($shop, $date->startOfDay()),
        ]);
    }

    /**
     * Get all available products for a shop by its initial.
     * Only returns products for active shops.
     */
    public function getProducts($initial)
    {
        $shop = Shop::where('initial', $initial)->where('is_active', true)->firstOrFail();
        $products = Product::where('shop_id', $shop->id)
            ->where('is_available', true)
            ->with(['variants', 'addons'])
            ->orderBy('sort_order')
            ->get();

        // Sold-out items stay in the list (greyed on the menu); categories drive the tabs.
        $categories = Category::where('shop_id', $shop->id)->orderBy('sort_order')->orderBy('id')->get();

        return response()->json([
            'products' => ProductResource::collection($products),
            'categories' => CategoryResource::collection($categories),
        ]);
    }

    /**
     * Get the status of a specific order using a tracking token.
     */
    public function getOrderStatus(Request $request, $orderId)
    {
        $request->validate([
            'token' => 'required|string',
        ]);

        $order = Order::with(['shop', 'items.product', 'table', 'voucher'])
            ->where('id', $orderId)
            ->where('tracking_token', $request->token)
            ->firstOrFail();

        return response()->json([
            'order' => new OrderResource($order),
            // For the receipt's "+N stamps · now M": the card's balance at this shop.
            'stamps_balance' => $order->customer_id ? Customer::whereKey($order->customer_id)->value('collect_points') : null,
        ]);
    }

    /**
     * Store a new public (guest or authenticated) order.
     * Total is always recalculated server-side from actual product prices.
     */
    public function storeOrder(StorePublicOrderRequest $request, OrderService $orders)
    {
        $shop = Shop::where('id', $request->validated('shop_id'))->where('is_active', true)->firstOrFail();

        try {
            $order = $orders->placePublicOrder($shop, $request->validated(), auth('sanctum')->user());
        } catch (ShopClosedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Order placed successfully',
            'order' => new OrderResource($order->fresh(['shop', 'items'])),
            'tracking_token' => $order->tracking_token,
        ]);
    }
}
