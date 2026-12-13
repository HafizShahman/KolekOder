<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Accounts\RegistrationService;
use App\Domain\Analytics\PlatformReport;
use App\Domain\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreTenantRequest;
use App\Http\Resources\ShopResource;
use App\Models\Shop;
use Illuminate\Http\Request;

class TenantController extends Controller
{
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
        app(Audit::class)->record('updated shop', $shop->is_active ? 'Shop turned back on' : 'Shop turned off', $shop);

        return response()->json([
            'message' => "Tenant '{$shop->shop_name}' ".($shop->is_active ? 'activated' : 'deactivated').'.',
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
