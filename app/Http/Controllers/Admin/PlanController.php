<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\PlanService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePlanRequest;
use App\Http\Resources\PlanResource;
use App\Models\Plan;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    public function __construct(private PlanService $plans) {}

    public function index()
    {
        return response()->json(['plans' => PlanResource::collection($this->plans->all())]);
    }

    public function store(SavePlanRequest $request)
    {
        return response()->json(['plan' => new PlanResource($this->plans->create($request->validated()))], 201);
    }

    public function update(SavePlanRequest $request, Plan $plan)
    {
        return response()->json(['plan' => new PlanResource($this->plans->update($plan, $request->validated()))]);
    }

    public function destroy(Plan $plan)
    {
        $this->plans->delete($plan);

        return response()->json(['message' => 'Plan deleted']);
    }

    public function reorder(Request $request)
    {
        $ids = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer|exists:plans,id'])['ids'];
        $this->plans->reorder($ids);

        return $this->index();
    }
}
