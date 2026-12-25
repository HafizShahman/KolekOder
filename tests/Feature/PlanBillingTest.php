<?php

namespace Tests\Feature;

use App\Domain\Billing\SubscriptionService;
use App\Domain\Billing\SubscriptionState;
use App\Domain\Payments\BillplzGateway;
use App\Domain\Platform\PlatformSettings;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopStaff;
use App\Models\User;
use App\Notifications\InvoiceReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlanBillingTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Carbon::setTestNow('2026-12-01 09:00:00');
        $this->shop = Shop::factory()->create();
    }

    private function plan(string $slug): Plan
    {
        return Plan::where('slug', $slug)->firstOrFail();
    }

    private function billing(): SubscriptionService
    {
        return app(SubscriptionService::class);
    }

    public function test_shops_without_a_plan_keep_everything(): void
    {
        $this->assertSame(SubscriptionState::NONE, $this->billing()->state($this->shop)->status);
        Sanctum::actingAs($this->shop->user);
        $this->getJson('/api/v1/shop/orders/board')->assertOk();
        $this->getJson('/api/v1/shop/billing/status')->assertOk()->assertJsonPath('limits.kds', true)->assertJsonPath('subscription.status', 'none');
    }

    public function test_trial_then_invoice_then_grace_then_suspension_and_paying_restores_it(): void
    {
        $admin = User::factory()->create(['role' => 'system_owner']);
        Sanctum::actingAs($admin);
        $this->putJson("/api/v1/admin/tenants/{$this->shop->id}/plan", ['plan_id' => $this->plan('starter')->id])
            ->assertOk()->assertJsonPath('trial_ends_at', '2026-12-15')->assertJsonPath('subscription.status', 'trial');

        // A week before the trial ends: invoice issued and the owner emailed.
        Carbon::setTestNow('2026-12-08 08:00:00');
        $this->assertSame(['issued' => 1, 'reminded' => 0], $this->billing()->runBilling());
        $invoice = Invoice::firstOrFail();
        $this->assertSame('49.00', $invoice->amount);
        $this->assertSame('2026-12-16', $invoice->period_start->toDateString());
        $this->assertSame('2027-01-15', $invoice->period_end->toDateString());
        Notification::assertSentTo($this->shop->user, InvoiceReminder::class);
        $this->assertSame(['issued' => 0, 'reminded' => 0], $this->billing()->runBilling()); // no duplicates

        // Unpaid after the trial: grace, then suspended.
        Carbon::setTestNow('2026-12-18 08:00:00');
        $this->assertSame(SubscriptionState::PAST_DUE, $this->billing()->state($this->shop->fresh())->status);
        $this->assertSame(1, $this->billing()->runBilling()['reminded']);

        Carbon::setTestNow('2026-12-23 08:00:00');
        $this->assertSame(SubscriptionState::SUSPENDED, $this->billing()->state($this->shop->fresh())->status);

        Sanctum::actingAs($this->shop->user);
        $this->getJson('/api/v1/shop/orders')->assertStatus(402)->assertJsonPath('code', 'subscription_suspended');
        $this->getJson('/api/v1/shop/settings')->assertOk();
        $this->getJson('/api/v1/shop/billing')->assertOk()->assertJsonPath('subscription.status', 'suspended')->assertJsonPath('invoices.0.status', 'open');
        $product = Product::factory()->for($this->shop)->create();
        $this->postJson('/api/v1/public/orders', ['shop_id' => $this->shop->id, 'items' => [['product_id' => $product->id, 'quantity' => 1]], 'customer_name' => 'A'])
            ->assertUnprocessable()->assertJsonValidationErrors('shop');

        // Paid by bank transfer, recorded by the system owner: a full month from today.
        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/invoices/{$invoice->id}/paid", ['notes' => 'Bank transfer'])->assertOk();
        $state = $this->billing()->state($this->shop->fresh());
        $this->assertSame(SubscriptionState::ACTIVE, $state->status);
        $this->assertSame('2027-01-22', $state->paidThrough->toDateString());
        Sanctum::actingAs($this->shop->user);
        $this->getJson('/api/v1/shop/orders')->assertOk();
    }

    public function test_invoice_paid_online_through_the_platform_billplz_account(): void
    {
        config(['billplz.platform' => ['api_key' => 'k', 'x_signature_key' => 'S-platform', 'collection_id' => 'c', 'sandbox' => true]]);
        config(['kolekoder.billing.online_payment' => true]);
        Http::fake(['*/v3/bills' => Http::response(['id' => 'inv1', 'url' => 'https://www.billplz-sandbox.com/bills/inv1', 'paid' => false, 'state' => 'due'])]);
        $this->billing()->changePlan($this->shop, $this->plan('pro'));
        $invoice = $this->billing()->issue($this->shop->fresh('plan'), today()->addDays(14));

        Sanctum::actingAs($this->shop->user);
        $this->postJson("/api/v1/shop/billing/invoices/{$invoice->id}/pay")->assertOk()->assertJsonPath('payment_url', 'https://www.billplz-sandbox.com/bills/inv1');
        $payment = Payment::firstOrFail();
        $this->assertSame($invoice->id, $payment->invoice_id);

        // Signed with the shop's key is not good enough: it must be the platform key.
        $body = ['id' => 'inv1', 'paid' => 'true', 'state' => 'paid'];
        $this->post("/api/v1/payments/billplz/{$payment->id}/callback", $body + ['x_signature' => BillplzGateway::signature($body, 'S-other')])->assertForbidden();
        $this->post("/api/v1/payments/billplz/{$payment->id}/callback", $body + ['x_signature' => BillplzGateway::signature($body, 'S-platform')])->assertOk();

        $this->assertSame(Invoice::PAID, $invoice->fresh()->status);
        $this->assertSame('2027-01-14', $this->shop->subscriptions()->first()->valid_until->toDateString());
    }

    public function test_renewal_notice_from_invoice_window_through_grace_and_suspension(): void
    {
        User::factory()->create(['role' => 'system_owner', 'email' => 'admin@kolekoder.test']);
        $this->billing()->changePlan($this->shop, $this->plan('pro')); // trial starts
        Sanctum::actingAs($this->shop->user);
        $end = $this->shop->fresh()->trial_ends_at->copy();

        // Eight days left: nothing yet. Seven: plan, amount and who to email.
        Carbon::setTestNow($end->copy()->subDays(8)->setTime(9, 0));
        $this->getJson('/api/v1/shop/billing/status')->assertOk()->assertJsonPath('renewal', null);
        Carbon::setTestNow($end->copy()->subDays(7)->setTime(9, 0));
        $this->getJson('/api/v1/shop/billing/status')->assertOk()
            ->assertJsonPath('renewal.plan', 'Pro')
            ->assertJsonPath('renewal.amount', 89)
            ->assertJsonPath('renewal.due_date', $end->toDateString())
            ->assertJsonPath('renewal.contact_email', 'admin@kolekoder.test')
            ->assertJsonPath('renewal.online_payment', false);

        // Grace: due by the end of grace, with the invoice number; the support address wins.
        $this->billing()->runBilling();
        app(PlatformSettings::class)->update(['support_email' => 'help@kolekoder.test']);
        Carbon::setTestNow($end->copy()->addDays(2)->setTime(9, 0));
        $this->getJson('/api/v1/shop/billing')->assertOk()
            ->assertJsonPath('subscription.status', 'past_due')
            ->assertJsonPath('renewal.due_date', $end->copy()->addDays(7)->toDateString())
            ->assertJsonPath('renewal.invoice_number', Invoice::firstOrFail()->number)
            ->assertJsonPath('renewal.contact_email', 'help@kolekoder.test')
            ->assertJsonPath('can_pay_online', false);

        Carbon::setTestNow($end->copy()->addDays(20)->setTime(9, 0));
        $this->getJson('/api/v1/shop/billing/status')->assertOk()
            ->assertJsonPath('subscription.status', 'suspended')
            ->assertJsonPath('renewal.plan', 'Pro')
            ->assertJsonPath('renewal.due_date', null);
    }

    public function test_online_payment_stays_off_until_switched_on_and_the_email_asks_for_the_admin(): void
    {
        config(['billplz.platform' => ['api_key' => 'k', 'x_signature_key' => 's', 'collection_id' => 'c', 'sandbox' => true]]);
        User::factory()->create(['role' => 'system_owner', 'email' => 'admin@kolekoder.test']);
        Http::fake();
        $this->billing()->changePlan($this->shop, $this->plan('pro'));
        $invoice = $this->billing()->sendReminder($this->shop->fresh('plan'));

        Sanctum::actingAs($this->shop->user);
        $this->postJson("/api/v1/shop/billing/invoices/{$invoice->id}/pay")->assertUnprocessable();
        Http::assertNothingSent();

        Notification::assertSentTo($this->shop->user, InvoiceReminder::class, function (InvoiceReminder $n) use ($invoice) {
            $mail = $n->toMail($this->shop->user);
            $text = implode(' ', array_merge($mail->introLines, $mail->outroLines));

            return str_contains($text, 'RM 89.00') && str_contains($text, 'admin@kolekoder.test')
                && str_contains($text, $invoice->number) && str_starts_with($mail->actionUrl, 'mailto:admin@kolekoder.test');
        });
    }

    public function test_plan_limits_gate_staff_kds_tables_and_tiers(): void
    {
        $this->billing()->changePlan($this->shop, $this->plan('solo'));
        Sanctum::actingAs($this->shop->user);

        $this->postJson('/api/v1/shop/staff', ['name' => 'Ali', 'email' => 'ali@example.com', 'role' => 'cashier'])
            ->assertStatus(422)->assertJsonFragment(['message' => 'Your plan is for the owner only. Upgrade in Billing to add staff.']);
        $this->getJson('/api/v1/shop/orders/board')->assertForbidden()->assertJsonPath('code', 'plan_limit');
        $this->putJson('/api/v1/shop/settings/ordering', ['tables_enabled' => true])->assertForbidden();
        $this->putJson('/api/v1/shop/loyalty/tiers', ['tiers' => []])->assertForbidden();
        $this->getJson('/api/v1/shop/staff')->assertOk()->assertJsonPath('seats.limit', 1);

        // Upgrade from Billing: Starter has KDS and 2 staff.
        $this->putJson('/api/v1/shop/billing/plan', ['plan_id' => $this->plan('starter')->id])->assertOk()->assertJsonPath('plan.slug', 'starter');
        $this->getJson('/api/v1/shop/orders/board')->assertOk();
        $this->getJson('/api/v1/shop/staff')->assertOk()->assertJsonPath('seats.limit', 3);

        // Downgrade refused while staff would not fit.
        ShopStaff::factory()->for($this->shop)->role('cashier')->create();
        $this->putJson('/api/v1/shop/billing/plan', ['plan_id' => $this->plan('solo')->id])->assertUnprocessable()->assertJsonValidationErrors('plan');
    }
}
