<?php

namespace App\Http\Controllers\Customer;

use App\Domain\Analytics\CustomerReport;
use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\OrderResource;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function apiIndex(Request $request, CustomerReport $report)
    {
        $overview = $report->overview($request->user());

        return response()->json([
            'stats' => $overview['stats'],
            'recentOrders' => OrderResource::collection($overview['recentOrders']),
        ]);
    }

    public function apiRewards(Request $request, CustomerReport $report)
    {
        return response()->json([
            'rewards' => CustomerResource::collection($report->rewards($request->user())),
        ]);
    }
}
