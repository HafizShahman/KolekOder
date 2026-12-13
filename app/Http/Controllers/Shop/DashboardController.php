<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Analytics\ShopReport;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Http\Resources\ShopResource;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function apiIndex(Request $request, ShopReport $report)
    {
        $shop = $request->user()->shop;
        $data = $report->forPeriod($shop, (string) $request->get('period', 'daily'));

        return response()->json(['shop' => new ShopResource($shop)] + array_merge($data, [
            'recentOrders' => OrderResource::collection($data['recentOrders']),
        ]));
    }
}
