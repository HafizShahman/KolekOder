<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Billing\PlanLimits;
use App\Domain\Billing\SubscriptionService;
use App\Domain\Payments\PaymentService;
use App\Domain\Staff\ShopPermission;
use App\Http\Controllers\Controller;
use App\Http\Resources\PlanResource;
use App\Models\Invoice;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Shop › Billing: plan, usage, invoices, change plan and pay. */
class BillingController extends Controller
{
    public function __construct(private SubscriptionService $subscriptions, private PlanLimits $limits) {}

    /** For every member: the plan state and limits (banner, hidden features). */
    public function status(Request $request)
    {
        $shop = $request->user()->shop;

        return response()->json([
            'plan' => $shop->plan ? $shop->plan->only(['id', 'name', 'slug']) : null,
            'limits' => $this->limits->for($shop),
            'subscription' => $this->subscriptions->state($shop)->toArray(),
            // The amount to pay is for those who run the shop, not every member.
            'renewal' => $request->user()->canInShop(ShopPermission::ManageShop) ? $this->subscriptions->renewalNotice($shop) : null,
        ]);
    }

    public function show(Request $request)
    {
        $shop = $request->user()->shop->load('plan');

        return response()->json([
            'plan' => $shop->plan ? new PlanResource($shop->plan) : null,
            'limits' => $this->limits->for($shop),
            'usage' => $this->subscriptions->usage($shop),
            'subscription' => $this->subscriptions->state($shop)->toArray() + ['next_invoice_on' => $this->subscriptions->periodEnd($shop)?->toDateString()],
            'plans' => PlanResource::collection(Plan::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()),
            'invoices' => $shop->invoices()->with('plan:id,name')->latest('issued_at')->limit(24)->get()
                ->map(fn (Invoice $i) => $i->only(['id', 'number', 'amount', 'period_start', 'period_end', 'status', 'issued_at', 'due_at', 'paid_at']) + ['plan' => $i->plan?->name]),
            'can_pay_online' => $this->subscriptions->onlinePayment(),
            'renewal' => $this->subscriptions->renewalNotice($shop),
        ]);
    }

    public function changePlan(Request $request)
    {
        $data = $request->validate(['plan_id' => ['required', Rule::exists('plans', 'id')->where('is_active', true)]]);
        $shop = $this->subscriptions->changePlan($request->user()->shop, Plan::findOrFail($data['plan_id']));

        return response()->json(['message' => "You're on {$shop->plan->name} now."] + $this->show($request)->getData(true));
    }

    public function pay(Request $request, Invoice $invoice, PaymentService $payments)
    {
        abort_unless($invoice->shop_id === $request->user()->shop->id, 404);
        abort_unless($invoice->status === Invoice::OPEN, 422, 'This invoice is not open.');
        abort_unless($this->subscriptions->onlinePayment(), 422, 'Online payment is not available yet. Email the admin to renew.');

        $payment = $payments->startForInvoice($invoice, $request->user());

        return response()->json(['payment_url' => $payment->url]);
    }
}
