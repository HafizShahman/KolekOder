<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Billing\PlanLimits;
use App\Domain\Ordering\TableService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\OrderingSettingsRequest;
use App\Http\Requests\Shop\TableRequest;
use App\Http\Resources\ShopTableResource;
use App\Models\Shop;
use App\Models\ShopTable;
use Illuminate\Http\Request;

/** Settings › Ordering & tables. */
class OrderingController extends Controller
{
    public function __construct(private TableService $tables) {}

    public function show(Request $request)
    {
        return response()->json($this->payload($request->user()->shop));
    }

    public function update(OrderingSettingsRequest $request)
    {
        if ($request->boolean('tables_enabled') && ! app(PlanLimits::class)->allows($request->user()->shop, 'tables')) {
            return response()->json(['message' => 'Table ordering is not on your plan. Upgrade in Billing.', 'code' => 'plan_limit', 'feature' => 'tables'], 403);
        }

        $shop = $this->tables->updateSettings($request->user()->shop, $request->validated());

        return response()->json(['message' => 'Ordering settings saved.'] + $this->payload($shop));
    }

    public function store(TableRequest $request)
    {
        $shop = $request->user()->shop;

        if ($request->has('count')) {
            $created = $this->tables->createMany($shop, (string) $request->validated('prefix'), $request->validated('from'), $request->validated('count'));

            return response()->json(['message' => "{$created->count()} table(s) added."] + $this->payload($shop), 201);
        }

        $table = $this->tables->create($shop, $request->validated('label'));

        return response()->json(['message' => "Table {$table->label} added.", 'table' => $this->row($shop, $table)], 201);
    }

    public function updateTable(TableRequest $request, ShopTable $table)
    {
        $this->authorize('update', $table);
        $table = $this->tables->update($table, $request->validated());

        return response()->json(['message' => 'Table updated.', 'table' => $this->row($request->user()->shop, $table)]);
    }

    public function rotate(Request $request, ShopTable $table)
    {
        $this->authorize('update', $table);
        $table = $this->tables->rotateQr($table);

        return response()->json(['message' => "New QR code for {$table->label}. Print it again.", 'table' => $this->row($request->user()->shop, $table)]);
    }

    public function destroy(ShopTable $table)
    {
        $this->authorize('update', $table);
        $this->tables->delete($table);

        return response()->json(['message' => 'Table removed.']);
    }

    private function payload(Shop $shop): array
    {
        return [
            'settings' => $shop->only(['tables_enabled', 'pickup_scheduling_enabled', 'pickup_slot_minutes', 'pickup_lead_minutes', 'pickup_slot_capacity', 'skip_preparing']),
            'tables' => $this->tables->forShop($shop)->map(fn ($t) => $this->row($shop, $t))->values(),
        ];
    }

    private function row(Shop $shop, ShopTable $table): array
    {
        return (new ShopTableResource($table))->resolve() + ['url' => $this->tables->url($shop, $table)];
    }
}
