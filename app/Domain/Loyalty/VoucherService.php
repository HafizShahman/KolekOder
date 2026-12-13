<?php

namespace App\Domain\Loyalty;

use App\Models\Promo;
use App\Models\Shop;
use Illuminate\Validation\ValidationException;

/** Voucher codes that take money off an order. */
class VoucherService
{
    /**
     * @return array{voucher: Promo, discount: float}
     *
     * @throws ValidationException when the code cannot be used on this order
     */
    public function quote(Shop $shop, string $code, float $subtotal, bool $lock = false): array
    {
        $query = Promo::where('shop_id', $shop->id)->where('type', 'voucher')->where('code', strtoupper(trim($code)));
        $voucher = $lock ? $query->lockForUpdate()->first() : $query->first();

        $fail = fn (string $m) => throw ValidationException::withMessages(['voucher_code' => $m]);

        if (! $voucher) {
            $fail('That voucher code is not valid.');
        }
        $state = $voucher->stateAt();
        if ($state === 'scheduled') {
            $fail('This voucher is not open yet.');
        }
        if ($state !== 'running') {
            $fail('This voucher has ended.');
        }
        if (! empty($voucher->weekdays) && ! in_array(now()->isoWeekday(), $voucher->weekdays, true)) {
            $fail('This voucher cannot be used today.');
        }
        if ($voucher->min_spend !== null && $subtotal < (float) $voucher->min_spend) {
            $fail('Spend RM '.number_format((float) $voucher->min_spend, 2).' to use this voucher.');
        }

        $value = (float) $voucher->discount_value;
        $discount = $voucher->discount_type === 'percent' ? round($subtotal * $value / 100, 2) : $value;

        return ['voucher' => $voucher, 'discount' => min($discount, $subtotal)];
    }

    /** Count a use; call inside the order's transaction after quote(lock: true). */
    public function redeem(Promo $voucher): void
    {
        $voucher->increment('uses');
    }

    public function release(Promo $voucher): void
    {
        if ($voucher->uses > 0) {
            $voucher->decrement('uses');
        }
    }
}
