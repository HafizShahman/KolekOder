<?php

namespace App\Domain\Payments;

use App\Models\ShopPaymentAccount;

/** The keys a gateway call uses: a shop's own account, or KolekOder's for plan invoices. */
final class GatewayCredentials
{
    public function __construct(
        public readonly string $apiKey,
        public readonly string $xSignatureKey,
        public readonly string $collectionId,
        public readonly bool $sandbox = false,
    ) {}

    public static function forShop(ShopPaymentAccount $account): self
    {
        return new self($account->api_key, $account->x_signature_key, $account->collection_id, $account->sandbox);
    }

    /** KolekOder's own Billplz account (config/billplz.php), or null when not set. */
    public static function platform(): ?self
    {
        $c = config('billplz.platform');

        return filled($c['api_key'] ?? null) && filled($c['x_signature_key'] ?? null) && filled($c['collection_id'] ?? null)
            ? new self($c['api_key'], $c['x_signature_key'], $c['collection_id'], (bool) ($c['sandbox'] ?? false))
            : null;
    }
}
