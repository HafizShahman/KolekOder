<?php

namespace App\Http\Controllers\Customer;

use App\Domain\Analytics\CustomerReport;
use App\Domain\Loyalty\PromoEngine;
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

    public function apiRewards(Request $request, CustomerReport $report, PromoEngine $engine)
    {
        // Each card with the customer's tier at that shop (null when the shop has no tiers).
        $rewards = $report->rewards($request->user())->map(function ($customer) use ($engine) {
            $progress = $engine->tierProgress($customer);

            return (new CustomerResource($customer))->resolve() + [
                'tier' => $progress['tier'] ? ['name' => $progress['tier']->name, 'multiplier' => (float) $progress['tier']->multiplier, 'perks' => $progress['tier']->perks] : null,
                'next_tier' => $progress['next'] ? ['name' => $progress['next']->name, 'stamps_to_go' => $progress['next']->min_stamps - $progress['yearly']] : null,
            ];
        });

        return response()->json(['rewards' => $rewards]);
    }
}
