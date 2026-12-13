<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Accounts\RegistrationService;
use App\Domain\Analytics\PlatformReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreTenantRequest;
use App\Http\Resources\ShopResource;
use App\Models\Shop;
use App\Models\Order;
use Illuminate\Http\Request;

class TenantController extends Controller
{
    public function index(Request $request)
    {
        $query = Shop::with('user')
            ->withCount('orders')
            ->withCount('products')
            ->withCount('customers');

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('shop_name', 'like', "%{$s}%")
                ->orWhereHas('user', fn($uq) => $uq->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")));
        }

        $tenants = $query->latest()->paginate(15)->withQueryString();

        return view('admin.tenants.index', compact('tenants'));
    }

    public function show(Shop $shop)
    {
        $shop->load('user');
        $totalOrders = Order::where('shop_id', $shop->id)->count();
        $totalSales = Order::where('shop_id', $shop->id)->where('status', 'completed')->sum('total_amount');
        $totalCups = Order::where('shop_id', $shop->id)->where('status', 'completed')->sum('total_cups');
        $products = $shop->products()->count();
        $customers = $shop->customers()->count();

        return view('admin.tenants.show', compact('shop', 'totalOrders', 'totalSales', 'totalCups', 'products', 'customers'));
    }

    public function toggleStatus(Shop $shop)
    {
        $shop->update(['is_active' => !$shop->is_active]);
        return back()->with('success', "Tenant '{$shop->shop_name}' " . ($shop->is_active ? 'activated' : 'deactivated') . '.');
    }

    public function apiIndex(Request $request, PlatformReport $report)
    {
        $tenants = $report->tenants($request->only('status', 'search'));

        return response()->json([
            'tenants' => $tenants->through(fn ($shop) => new ShopResource($shop)),
        ]);
    }

    public function apiShow(Shop $shop, PlatformReport $report)
    {
        return response()->json(['shop' => new ShopResource($shop->load('user'))] + $report->tenantTotals($shop));
    }

    public function apiToggleStatus(Shop $shop)
    {
        $shop->update(['is_active' => ! $shop->is_active]);

        return response()->json([
            'message' => "Tenant '{$shop->shop_name}' " . ($shop->is_active ? 'activated' : 'deactivated') . '.',
            'is_active' => $shop->is_active,
        ]);
    }

    public function apiCreate(StoreTenantRequest $request, RegistrationService $registration)
    {
        $shop = $registration->registerShop(
            $request->validated('name'),
            $request->validated('email'),
            $request->validated('password'),
            $request->validated('shop_name'),
            $request->validated('initial'),
        );

        return response()->json([
            'message' => "Tenant '{$shop->shop_name}' created successfully.",
            'shop' => new ShopResource($shop->load('user')),
        ], 201);
    }
}
