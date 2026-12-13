<?php

namespace App\Domain\Payments;

use App\Domain\Billing\SubscriptionService;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStatus;
use App\Events\NewOrderReceived;
use App\Events\OrderStatusUpdated;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shop;
use App\Models\ShopPaymentAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Online payment for QR orders through the shop's own Billplz account.
 * An order paid online is held from the shop ("awaiting") until Billplz
 * confirms it, then released to the order screens like any new order.
 */
class PaymentService
{
    public const METHODS = ['fpx', 'duitnow_qr'];

    public function __construct(private PaymentGateway $gateway) {}

    public function account(Shop $shop): ?ShopPaymentAccount
    {
        return ShopPaymentAccount::where('shop_id', $shop->id)->where('is_active', true)->first();
    }

    public function onlineAvailable(Shop $shop): bool
    {
        return $this->account($shop) !== null;
    }

    /**
     * Create the Billplz bill for an awaiting order and return the payment
     * (its url is where the customer pays).
     *
     * @param  array{name: string, phone?: ?string, email?: ?string}  $payer
     */
    public function startForOrder(Order $order, string $method, array $payer): Payment
    {
        $account = $this->account($order->shop) ?? throw ValidationException::withMessages(['payment' => 'This shop does not take online payment.']);

        $payment = Payment::create([
            'shop_id' => $order->shop_id,
            'order_id' => $order->id,
            'gateway' => $account->gateway,
            'amount' => $order->total_amount,
            'method' => $method,
        ]);

        $bill = $this->gateway->createBill(GatewayCredentials::forShop($account), [
            'amount' => (float) $order->total_amount,
            'name' => $payer['name'],
            'email' => $payer['email'] ?? null,
            'mobile' => self::mobile($payer['phone'] ?? null),
            'description' => "{$order->shop->shop_name} order #{$order->order_number}",
            'reference' => $order->order_number,
            'callback_url' => url("/api/payments/billplz/{$payment->id}/callback"),
            'redirect_url' => url("/api/payments/billplz/{$payment->id}/return"),
            'bank_code' => $method === 'duitnow_qr' ? config('billplz.duitnow_bank_code') : null,
        ]);

        $payment->update(['ref' => $bill->ref, 'url' => $bill->url]);

        return $payment;
    }

    /** A KolekOder plan invoice, paid to the platform's Billplz account. */
    public function startForInvoice(Invoice $invoice, User $payer): Payment
    {
        $credentials = GatewayCredentials::platform() ?? throw ValidationException::withMessages(['payment' => 'Online payment for invoices is not set up yet. Please pay by bank transfer.']);

        $payment = Payment::create([
            'shop_id' => $invoice->shop_id,
            'invoice_id' => $invoice->id,
            'gateway' => 'billplz',
            'amount' => $invoice->amount,
            'method' => 'online',
        ]);

        $bill = $this->gateway->createBill($credentials, [
            'amount' => (float) $invoice->amount,
            'name' => $invoice->shop->shop_name,
            'email' => $payer->email,
            'mobile' => self::mobile($payer->phone),
            'description' => "KolekOder {$invoice->plan?->name} plan, invoice {$invoice->number}",
            'reference' => $invoice->number,
            'callback_url' => url("/api/payments/billplz/{$payment->id}/callback"),
            'redirect_url' => url("/api/payments/billplz/{$payment->id}/return"),
            'bank_code' => null,
        ]);
        $payment->update(['ref' => $bill->ref, 'url' => $bill->url]);

        return $payment;
    }

    /** Billplz's server-to-server POST. False when the signature does not match. */
    public function handleCallback(Payment $payment, array $params): bool
    {
        if (! $this->signed($payment, $params) || ($params['id'] ?? null) !== $payment->ref) {
            return false;
        }
        if (filter_var($params['paid'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $this->markPaid($payment, $params);
        }

        return true;
    }

    /** The customer coming back from Billplz. Returns where to send them. */
    public function handleReturn(Payment $payment, array $query): string
    {
        $data = $query['billplz'] ?? [];
        if ($this->signed($payment, $query) && ($data['id'] ?? null) === $payment->ref
            && filter_var($data['paid'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $this->markPaid($payment, ['return' => $data]);
        }

        $base = rtrim(config('app.frontend_url'), '/');
        if ($payment->invoice_id) {
            return "{$base}/shop/billing?payment=".($payment->fresh()->status === 'paid' ? 'paid' : 'unpaid');
        }
        $order = $payment->order()->with('shop:id,initial')->first();

        return $order
            ? "{$base}/order/{$order->shop->initial}/status/{$order->id}?payment=".($payment->fresh()->status === 'paid' ? 'paid' : 'unpaid')
            : $base;
    }

    /** Paid once only, however many callbacks and returns arrive. */
    public function markPaid(Payment $payment, array $payload = []): void
    {
        $released = DB::transaction(function () use ($payment, $payload) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($locked->status === 'paid') {
                return null;
            }
            $locked->update(['status' => 'paid', 'paid_at' => now(), 'payload' => $payload]);

            if ($locked->invoice_id) {
                app(SubscriptionService::class)->markInvoicePaid(Invoice::findOrFail($locked->invoice_id), "Billplz {$locked->ref}");

                return null;
            }

            $order = Order::whereKey($locked->order_id)->lockForUpdate()->first();
            if (! $order) {
                return null;
            }
            $wasHeld = $order->payment_status === 'awaiting';
            $order->update(['payment_status' => 'paid', 'payment_method' => $locked->method ?? 'online', 'paid_at' => now()]);

            return $wasHeld && $order->status !== OrderStatus::Cancelled ? $order : null;
        });

        if ($released) {
            // Now the shop sees it.
            broadcast(new NewOrderReceived($released->fresh(['shop', 'items.product', 'customer', 'table'])));
            broadcast(new OrderStatusUpdated($released->fresh()));
        }
    }

    /**
     * Cancel online orders nobody paid for in time (stock and voucher come
     * back). Checks Billplz first, so a late payment is never lost.
     */
    public function expireStale(OrderService $orders): int
    {
        $cancelled = 0;
        $cutoff = now()->subMinutes(config('billplz.order_timeout_minutes'));

        Order::where('payment_status', 'awaiting')->where('created_at', '<', $cutoff)->with('shop')->each(function (Order $order) use ($orders, &$cancelled) {
            $payment = Payment::where('order_id', $order->id)->where('status', 'pending')->latest('id')->first();
            $account = $this->account($order->shop);

            if ($payment?->ref && $account) {
                try {
                    $bill = $this->gateway->getBill(GatewayCredentials::forShop($account), $payment->ref);
                    if ($bill->paid) {
                        $this->markPaid($payment, ['checked' => $bill->raw]);

                        return;
                    }
                    $this->gateway->deleteBill(GatewayCredentials::forShop($account), $payment->ref);
                } catch (Throwable $e) {
                    Log::warning('Could not check an unpaid bill', ['payment' => $payment->id, 'error' => $e->getMessage()]);

                    return; // try again next run
                }
            }

            $payment?->update(['status' => 'cancelled']);
            $order->update(['payment_status' => 'unpaid']);
            $orders->changeStatus($order, OrderStatus::Cancelled);
            $cancelled++;
        });

        return $cancelled;
    }

    private function signed(Payment $payment, array $params): bool
    {
        $credentials = $payment->invoice_id
            ? GatewayCredentials::platform()
            : (($account = ShopPaymentAccount::where('shop_id', $payment->shop_id)->first()) ? GatewayCredentials::forShop($account) : null);

        return $credentials && $this->gateway->signatureValid($credentials, $params);
    }

    /** Billplz wants 60123456789: digits with the country code. */
    public static function mobile(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (str_starts_with($digits, '0')) {
            $digits = '6'.$digits;
        }

        return strlen($digits) >= 10 && strlen($digits) <= 13 ? $digits : null;
    }
}
