<?php

namespace App\Domain\Payments;

/** What a gateway says about one bill. */
final class GatewayBill
{
    public function __construct(
        public readonly string $ref,
        public readonly string $url,
        public readonly bool $paid,
        public readonly string $state,
        public readonly ?string $paidAt = null,
        public readonly array $raw = [],
    ) {}
}
