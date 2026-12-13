<?php

namespace App\Http\Controllers\Api;

use App\Domain\Orders\OrderService;
use App\Domain\Orders\ShopClosedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StorePublicOrderRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\OrderResource;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Http\Request;

class PublicShopController extends Controller
{
    /**
     * Get basic shop branding info by its initial.
     */
    public function getShop($initial)
    {
        $shop = Shop::where('initial', $initial)->where('is_active', true)->firstOrFail();

        // Only expose branding/loyalty fields — never internal data like user_id.
        return response()->json(['shop' => $shop->only([
            'id', 'shop_name', 'initial', 'shop_logo', 'shop_address',
            'color_setting', 'redemption_threshold', 'redemption_reward', 'is_active',
            'operation_hours', 'day_start_time',
        ])]);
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

        $order = Order::with(['shop', 'items.product'])
            ->where('id', $orderId)
            ->where('tracking_token', $request->token)
            ->firstOrFail();

        return response()->json(['order' => new OrderResource($order)]);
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
