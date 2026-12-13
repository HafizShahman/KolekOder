<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Orders\OrderQuery;
use App\Domain\Orders\OrderService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\StoreShopOrderRequest;
use App\Http\Requests\Shop\UpdateOrderStatusRequest;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\OrderResource;
use App\Http\Resources\ProductResource;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders, private OrderQuery $query)
    {
    }

    // ─── Legacy Blade pages (removed in #3) ──────────────────────

    public function index(Request $request)
    {
        $shop = auth()->user()->shop;
        $query = Order::with(['customer', 'items.product'])
            ->where('shop_id', $shop->id)
            ->where('is_archived', 0)
            ->latest();

        if ($request->filled('status')) $query->where('status', $request->status);
        if ($request->filled('type')) $query->where('type', $request->type);
        if ($request->filled('from')) $query->whereDate('created_at', '>=', $request->from);
        if ($request->filled('to')) $query->whereDate('created_at', '<=', $request->to);
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('order_number', 'like', "%{$s}%")
                ->orWhereHas('customer', fn($cq) => $cq->where('name', 'like', "%{$s}%")));
        }

        $orders = $query->paginate(15)->withQueryString();

        // Stats scoped to unarchived orders, matching the list above
        $statsQuery = Order::where('shop_id', $shop->id)->where('is_archived', 0);
        $totalOrders = (clone $statsQuery)->count();
        $pendingCount = (clone $statsQuery)->where('status', 'pending')->count();
        $preparingCount = (clone $statsQuery)->where('status', 'preparing')->count();
        $completedCount = (clone $statsQuery)->where('status', 'completed')->count();

        return view('shop.orders.index', compact('orders', 'totalOrders', 'pendingCount', 'preparingCount', 'completedCount'));
    }

    public function create()
    {
        $shop = auth()->user()->shop;
        $products = Product::with(['variants', 'addons'])
            ->where('shop_id', $shop->id)
            ->where('is_available', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $customers = Customer::where('shop_id', $shop->id)->orderBy('name')->get();
        return view('shop.orders.create', compact('products', 'customers'));
    }

    public function store(Request $request)
    {
        $shop = auth()->user()->shop;

        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('shop_id', $shop->id)],
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.variant' => 'nullable|string',
            'items.*.addons' => 'nullable|array',
            'items.*.note' => 'nullable|string|max:200',
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('shop_id', $shop->id)],
            'notes' => 'nullable|string|max:500',
        ]);

        $order = $this->orders->placeShopOrder($shop, $data);

        return redirect()->route('shop.orders.index')->with('success', "Order {$order->order_number} created!");
    }

    public function show(Order $order)
    {
        $shop = auth()->user()->shop;
        abort_if($order->shop_id !== $shop->id, 403);
        $order->load(['customer', 'items.product']);
        return view('shop.orders.show', compact('order'));
    }

    public function updateStatus(Request $request, Order $order)
    {
        $this->authorize('update', $order);
        $request->validate(['status' => 'required|in:pending,preparing,completed,cancelled']);

        $this->orders->changeStatus($order, $request->status);

        return back()->with('success', "Order {$order->order_number} updated to {$request->status}.");
    }

    // ─── API ─────────────────────────────────────────────────────

    public function apiIndex(Request $request)
    {
        $shop = $request->user()->shop;
        $filters = $request->only('status', 'type', 'from', 'to', 'search');

        return response()->json([
            'orders' => $this->query->activeForShop($shop, $filters)->through(fn ($o) => new OrderResource($o)),
            'stats' => $this->query->activeStats($shop, $filters),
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
        $order = $this->orders->placeShopOrder($request->user()->shop, $request->validated());

        return response()->json([
            'message' => 'Order created successfully!',
            'order' => new OrderResource($order->load(['customer', 'items.product'])),
        ], 201);
    }

    public function apiShow(Order $order)
    {
        $this->authorize('view', $order);

        return response()->json([
            'order' => new OrderResource($order->load(['customer', 'items.product'])),
        ]);
    }

    public function apiUpdateStatus(UpdateOrderStatusRequest $request, Order $order)
    {
        $order = $this->orders->changeStatus($order, $request->validated('status'));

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
