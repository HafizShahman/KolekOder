<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\SubscriptionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSubscriptionRequest;
use App\Http\Resources\ShopSubscriptionResource;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Shop;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(private SubscriptionService $subscriptions) {}

    public function apiStore(StoreSubscriptionRequest $request, Shop $shop)
    {
        $subscription = $this->subscriptions->record($shop, $request->validated());

        return response()->json([
            'message' => 'Subscription recorded successfully',
            'subscription' => new ShopSubscriptionResource($subscription),
        ]);
    }

    /** Put the shop on a plan (starts the plan's trial for a new paid shop). */
    public function changePlan(Request $request, Shop $shop)
    {
        $data = $request->validate(['plan_id' => 'required|exists:plans,id', 'trial' => 'sometimes|boolean']);
        $shop = $this->subscriptions->changePlan($shop, Plan::findOrFail($data['plan_id']), $data['trial'] ?? true);

        return response()->json([
            'message' => "{$shop->shop_name} is on {$shop->plan->name}.",
            'plan_id' => $shop->plan_id,
            'trial_ends_at' => $shop->trial_ends_at?->toDateString(),
            'subscription' => $this->subscriptions->state($shop)->toArray(),
        ]);
    }

    public function invoices(Shop $shop)
    {
        return response()->json(['invoices' => $shop->invoices()->latest('issued_at')->get()]);
    }

    /** Paid outside Billplz (bank transfer): extends the plan like an online payment. */
    public function markPaid(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->status === Invoice::OPEN, 422, 'This invoice is not open.');
        $sub = $this->subscriptions->markInvoicePaid($invoice, $request->validate(['notes' => 'nullable|string|max:255'])['notes'] ?? null);

        return response()->json(['message' => "Invoice {$invoice->number} marked paid.", 'subscription' => new ShopSubscriptionResource($sub)]);
    }

    public function apiIndex(Shop $shop)
    {
        return response()->json([
            'subscriptions' => ShopSubscriptionResource::collection($this->subscriptions->history($shop)),
        ]);
    }
}
