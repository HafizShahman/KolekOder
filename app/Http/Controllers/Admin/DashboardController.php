<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Analytics\PlatformReport;
use App\Domain\Loyalty\StampService;
use App\Http\Controllers\Controller;
use App\Http\Resources\ShopResource;

class DashboardController extends Controller
{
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
