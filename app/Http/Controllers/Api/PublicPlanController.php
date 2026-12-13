<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;

/** The landing page's pricing: active plans only, nothing about shops on them. */
class PublicPlanController extends Controller
{
    public function index(): JsonResponse
    {
        $plans = Plan::where('is_active', true)->orderBy('sort_order')->orderBy('price')->get()
            ->map(fn (Plan $p) => [
                'name' => $p->name,
                'slug' => $p->slug,
                'description' => $p->description,
                'price' => (float) $p->price,
                'trial_days' => $p->trial_days,
                'limits' => array_merge(Plan::LIMITS, $p->limits ?? []),
            ]);

        return response()->json(['plans' => $plans]);
    }
}
