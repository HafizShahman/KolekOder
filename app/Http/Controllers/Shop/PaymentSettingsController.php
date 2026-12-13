<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Audit\Audit;
use App\Domain\Payments\GatewayCredentials;
use App\Domain\Payments\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Models\ShopPaymentAccount;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Settings › Payments: pay at the counter, and the shop's own Billplz account. */
class PaymentSettingsController extends Controller
{
    public function show(Request $request)
    {
        return response()->json($this->state($request->user()->shop));
    }

    public function update(Request $request, PaymentGateway $gateway)
    {
        $shop = $request->user()->shop;
        $data = $request->validate([
            'pay_at_counter' => 'sometimes|boolean',
            'online' => 'sometimes|array',
            'online.enabled' => 'sometimes|boolean',
            'online.collection_id' => 'sometimes|string|max:40',
            'online.api_key' => 'sometimes|nullable|string|max:100',
            'online.x_signature_key' => 'sometimes|nullable|string|max:100',
            'online.sandbox' => 'sometimes|boolean',
        ]);

        $account = ShopPaymentAccount::firstWhere('shop_id', $shop->id);
        $online = $data['online'] ?? null;

        if ($online && (filled($online['api_key'] ?? null) || filled($online['x_signature_key'] ?? null) || isset($online['collection_id']) || isset($online['sandbox']))) {
            $account ??= new ShopPaymentAccount(['shop_id' => $shop->id]);
            // Keys are write-only: blank keeps the saved one.
            foreach (['api_key', 'x_signature_key'] as $k) {
                if (filled($online[$k] ?? null)) {
                    $account->{$k} = trim($online[$k]);
                }
            }
            foreach (['collection_id', 'sandbox'] as $k) {
                if (array_key_exists($k, $online)) {
                    $account->{$k} = is_string($online[$k]) ? trim($online[$k]) : $online[$k];
                }
            }
            if (! $account->api_key || ! $account->x_signature_key || ! $account->collection_id) {
                throw ValidationException::withMessages(['online' => 'Add the API key, X Signature key and collection ID from your Billplz account.']);
            }
            if (! $gateway->verify(GatewayCredentials::forShop($account))) {
                throw ValidationException::withMessages(['online' => 'Billplz did not accept these details. Check the API key, collection ID and Sandbox setting.']);
            }
            $account->verified_at = now();
            $account->save();
        }

        if ($online && array_key_exists('enabled', $online)) {
            if ($online['enabled'] && ! $account) {
                throw ValidationException::withMessages(['online' => 'Connect your Billplz account first.']);
            }
            $account?->update(['is_active' => $online['enabled']]);
        }

        $counter = $data['pay_at_counter'] ?? $shop->pay_at_counter;
        if (! $counter && ! ($account?->fresh()?->is_active)) {
            throw ValidationException::withMessages(['pay_at_counter' => 'Keep pay at the counter on until online payment is connected.']);
        }
        $before = $this->state($shop);
        $shop->update(['pay_at_counter' => $counter]);
        $after = $this->state($shop->fresh());

        $changes = [];
        if ($account?->wasChanged('verified_at') || $account?->wasRecentlyCreated) {
            $changes[] = 'Billplz details saved (collection '.$account->collection_id.($account->sandbox ? ', sandbox' : '').')';
        }
        if ($before['online']['enabled'] !== $after['online']['enabled']) {
            $changes[] = 'online payment '.($after['online']['enabled'] ? 'on' : 'off');
        }
        if ($before['pay_at_counter'] !== $after['pay_at_counter']) {
            $changes[] = 'pay at counter '.($after['pay_at_counter'] ? 'on' : 'off');
        }
        $changes && app(Audit::class)->record('updated payments', ucfirst(implode(', ', $changes)), $shop);

        return response()->json(['message' => 'Payment settings saved.'] + $after);
    }

    private function state($shop): array
    {
        $account = ShopPaymentAccount::firstWhere('shop_id', $shop->id);

        return [
            'pay_at_counter' => (bool) $shop->pay_at_counter,
            'online' => [
                'connected' => (bool) $account,
                'enabled' => (bool) $account?->is_active,
                'gateway' => 'billplz',
                'collection_id' => $account?->collection_id,
                'sandbox' => (bool) $account?->sandbox,
                'verified_at' => $account?->verified_at,
                // Show only the end of the key so the owner can tell which one is saved.
                'api_key_hint' => $account ? '••••'.substr($account->api_key, -4) : null,
            ],
        ];
    }
}
