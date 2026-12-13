<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Domain\Analytics\PlatformReport;
use App\Domain\Loyalty\StampService;
use App\Http\Resources\ShopResource;
use App\Models\Order;
use App\Models\Shop;

class DashboardController extends Controller
{
    public function index()
    {
        $totalIncome = Order::where('status', 'completed')->sum('total_amount');
        $totalTenants = Shop::count();
        $activeTenants = Shop::where('is_active', true)->count();
        $inactiveTenants = Shop::where('is_active', false)->count();
        $totalOrders = Order::count();
        $totalCups = Order::where('status', 'completed')->sum('total_cups');

        $recentShops = Shop::with('user')->latest()->take(5)->get();

        return view('admin.dashboard', compact(
            'totalIncome',
            'totalTenants',
            'activeTenants',
            'inactiveTenants',
            'totalOrders',
            'totalCups',
            'recentShops'
        ));
    }

    public function apiIndex(PlatformReport $report)
    {
        $overview = $report->overview();

        return response()->json(array_merge($overview, [
            'recentShops' => ShopResource::collection($overview['recentShops']),
        ]));
    }

    public function apiRecalculatePoints(StampService $stamps)
    {
        return response()->json([
            'message' => 'Points recalculated successfully.',
            'affected_customers' => $stamps->recalculateAll(),
        ]);
    }
}
