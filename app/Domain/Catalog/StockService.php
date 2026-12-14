<?php

namespace App\Domain\Catalog;

use App\Domain\Audit\Audit;
use App\Events\ProductStockLow;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sold-out flags and optional stock counts.
 *
 * A product with stock_qty null is not stock-tracked: only its sold-out flag
 * matters. A tracked product turns sold out by itself when it reaches 0 and
 * comes back when restocked.
 */
class StockService
{
    /** Mark a product sold out (or back on sale) by hand. */
    public function setSoldOut(Product $product, bool $soldOut): Product
    {
        $product->update(['is_sold_out' => $soldOut]);

        return $product->refresh();
    }

    public function setVariantSoldOut(ProductVariant $variant, bool $soldOut): ProductVariant
    {
        $variant->update(['is_sold_out' => $soldOut]);

        return $variant->refresh();
    }

    /**
     * Set (or stop) stock tracking. qty null = not tracked.
     * Restocking above 0 clears the sold-out flag; 0 sets it.
     */
    public function setStock(Product $product, ?int $qty, ?int $lowThreshold): Product
    {
        $attributes = ['stock_qty' => $qty, 'low_stock_threshold' => $lowThreshold];
        if ($qty !== null) {
            $attributes['is_sold_out'] = $qty === 0;
        }
        $product->update($attributes);

        return $product->refresh();
    }

    /**
     * Fail when an order line cannot be served.
     *
     * @throws OutOfStockException
     */
    public function assertCanSell(Product $product, ?string $variantName, int $qty): void
    {
        if ($product->is_sold_out) {
            throw new OutOfStockException($product->id, "{$product->name} is sold out.");
        }

        if ($variantName !== null) {
            $variant = $product->variants->firstWhere('name', $variantName);
            if ($variant?->is_sold_out) {
                throw new OutOfStockException($product->id, "{$product->name} ({$variantName}) is sold out.");
            }
        }

        if ($product->stock_qty !== null && $product->stock_qty < $qty) {
            throw new OutOfStockException(
                $product->id,
                $product->stock_qty === 0
                    ? "{$product->name} is sold out."
                    : "Only {$product->stock_qty} {$product->name} left."
            );
        }
    }

    /**
     * Take ordered quantities off tracked stock. Call inside the order's
     * transaction: rows are locked so two orders cannot oversell.
     *
     * @param  array<int, int>  $quantities  product id => quantity
     * @param  bool  $strict  false = never refuse, floor at 0 (re-opening a cancelled order)
     *
     * @throws OutOfStockException
     */
    public function deduct(array $quantities, bool $strict = true): void
    {
        $this->adjust($quantities, -1, $strict);
    }

    /** Put quantities back (e.g. the order was cancelled). */
    public function restore(array $quantities): void
    {
        $this->adjust($quantities, 1, strict: false);
    }

    /** Tracked products at or below their threshold, or sold out, for the alert list. */
    public function lowStock(Shop $shop): Collection
    {
        return Product::where('shop_id', $shop->id)
            ->where(function ($q) {
                $q->where('is_sold_out', true)
                    ->orWhere(fn ($q) => $q->whereNotNull('stock_qty')
                        ->whereNotNull('low_stock_threshold')
                        ->whereColumn('stock_qty', '<=', 'low_stock_threshold'));
            })
            ->orderBy('sort_order')
            ->get();
    }

    private function adjust(array $quantities, int $direction, bool $strict): void
    {
        DB::transaction(function () use ($quantities, $direction, $strict) {
            $products = Product::whereIn('id', array_keys($quantities))
                ->whereNotNull('stock_qty')
                ->lockForUpdate()
                ->get();

            foreach ($products as $product) {
                $qty = $quantities[$product->id];
                $before = $product->stock_qty;

                if ($direction < 0 && $strict && $before < $qty) {
                    throw new OutOfStockException(
                        $product->id,
                        $before === 0 ? "{$product->name} is sold out." : "Only {$before} {$product->name} left."
                    );
                }

                $after = max(0, $before + $direction * $qty);
                // Orders move stock all day: that is not an audited change.
                app(Audit::class)->quietly(fn () => $product->update([
                    'stock_qty' => $after,
                    'is_sold_out' => $after === 0 ? true : ($before === 0 ? false : $product->is_sold_out),
                ]));

                if ($direction < 0 && $this->crossedLow($product, $before, $after)) {
                    broadcast(new ProductStockLow($product));
                }
            }
        });
    }

    /** True the first time a deduction reaches the threshold or zero. */
    private function crossedLow(Product $product, int $before, int $after): bool
    {
        if ($after === 0) {
            return $before > 0;
        }
        $threshold = $product->low_stock_threshold;

        return $threshold !== null && $before > $threshold && $after <= $threshold;
    }
}
