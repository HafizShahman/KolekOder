<?php

namespace App\Domain\Payments;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Billplz API v3 bills (FPX, DuitNow QR and cards on the Billplz page).
 * Callbacks and returns are checked with the X Signature (HMAC-SHA256).
 */
class BillplzGateway implements PaymentGateway
{
    public function createBill(GatewayCredentials $credentials, array $bill): GatewayBill
    {
        $body = array_filter([
            'collection_id' => $credentials->collectionId,
            'email' => $bill['email'] ?? null,
            'mobile' => $bill['mobile'] ?? null,
            'name' => mb_substr($bill['name'], 0, 255),
            'amount' => (int) round($bill['amount'] * 100),
            'callback_url' => $bill['callback_url'],
            'redirect_url' => $bill['redirect_url'],
            'description' => mb_substr($bill['description'], 0, 200),
            'reference_1_label' => $bill['bank_code'] ? 'Bank Code' : 'Reference',
            'reference_1' => $bill['bank_code'] ?: mb_substr($bill['reference'], 0, 120),
        ], fn ($v) => $v !== null && $v !== '');

        // Billplz needs an email or a mobile number.
        if (empty($body['email']) && empty($body['mobile'])) {
            $body['email'] = config('billplz.fallback_email');
        }

        $data = $this->client($credentials)->asForm()->post('v3/bills', $body)->throw()->json();
        $bill = $this->toBill($data);

        // Skip the bank list when a bank or DuitNow QR was picked already.
        return isset($body['reference_1_label']) && $body['reference_1_label'] === 'Bank Code'
            ? new GatewayBill($bill->ref, $bill->url.'?auto_submit=true', $bill->paid, $bill->state, $bill->paidAt, $bill->raw)
            : $bill;
    }

    public function getBill(GatewayCredentials $credentials, string $ref): GatewayBill
    {
        return $this->toBill($this->client($credentials)->get('v3/bills/'.rawurlencode($ref))->throw()->json());
    }

    public function deleteBill(GatewayCredentials $credentials, string $ref): void
    {
        $this->client($credentials)->delete('v3/bills/'.rawurlencode($ref)); // 422 when already paid: ignore
    }

    public function verify(GatewayCredentials $credentials): bool
    {
        return $this->client($credentials)->get('v3/collections/'.rawurlencode($credentials->collectionId))->successful();
    }

    public function signatureValid(GatewayCredentials $credentials, array $params): bool
    {
        // A return arrives as billplz[id], billplz[paid]…; flatten to billplzid, billplzpaid….
        if (isset($params['billplz']) && is_array($params['billplz'])) {
            $flat = [];
            foreach ($params['billplz'] as $k => $v) {
                $flat['billplz'.$k] = $v;
            }
            $params = $flat;
            $given = $params['billplzx_signature'] ?? null;
            unset($params['billplzx_signature']);
        } else {
            $given = $params['x_signature'] ?? null;
            unset($params['x_signature']);
        }

        return is_string($given) && hash_equals(self::signature($params, $credentials->xSignatureKey), $given);
    }

    /** Billplz X Signature: "keyvalue" pairs sorted case-insensitively, joined with |, HMAC-SHA256. */
    public static function signature(array $params, string $key): string
    {
        $parts = [];
        foreach ($params as $k => $v) {
            $parts[] = $k.(is_bool($v) ? ($v ? 'true' : 'false') : (string) $v);
        }
        usort($parts, fn ($a, $b) => strcasecmp($a, $b));

        return hash_hmac('sha256', implode('|', $parts), $key);
    }

    private function client(GatewayCredentials $credentials): PendingRequest
    {
        $base = $credentials->sandbox ? 'https://www.billplz-sandbox.com/api/' : 'https://www.billplz.com/api/';

        return Http::baseUrl($base)->withBasicAuth($credentials->apiKey, '')->acceptJson()->timeout(15);
    }

    private function toBill(?array $data): GatewayBill
    {
        if (! $data || empty($data['id']) || empty($data['url'])) {
            throw new RuntimeException('Billplz did not return a bill.');
        }

        return new GatewayBill($data['id'], $data['url'], (bool) ($data['paid'] ?? false), (string) ($data['state'] ?? 'due'), $data['paid_at'] ?? null, $data);
    }
}
