<?php

namespace App\Domain\Ordering;

use App\Models\Shop;
use App\Models\ShopTable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** A shop's tables and their QR codes, plus its ordering settings. */
class TableService
{
    public function forShop(Shop $shop): Collection
    {
        return $shop->tables()->get();
    }

    public function create(Shop $shop, string $label): ShopTable
    {
        return $shop->tables()->create([
            'label' => $label,
            'sort_order' => (int) $shop->tables()->max('sort_order') + 1,
        ]);
    }

    /** Add T1..Tn style tables in one go, skipping labels that exist. */
    public function createMany(Shop $shop, string $prefix, int $from, int $count): Collection
    {
        return DB::transaction(function () use ($shop, $prefix, $from, $count) {
            $existing = $shop->tables()->pluck('label')->all();

            return collect(range($from, $from + $count - 1))
                ->map(fn ($n) => $prefix.$n)
                ->reject(fn ($label) => in_array($label, $existing, true))
                ->map(fn ($label) => $this->create($shop, $label))
                ->values();
        });
    }

    public function update(ShopTable $table, array $data): ShopTable
    {
        $table->update($data);

        return $table;
    }

    /** A new QR token: printed codes for this table stop working. */
    public function rotateQr(ShopTable $table): ShopTable
    {
        $table->update(['qr_token' => ShopTable::newToken()]);

        return $table;
    }

    public function delete(ShopTable $table): void
    {
        $table->delete();
    }

    public function updateSettings(Shop $shop, array $settings): Shop
    {
        $shop->update($settings);

        return $shop;
    }

    /**
     * The active table of this shop that a QR token points at.
     *
     * @throws OrderingException
     */
    public function resolve(Shop $shop, ?string $token = null, ?int $id = null): ShopTable
    {
        if (! $shop->tables_enabled) {
            throw new OrderingException('This shop does not take table orders.', 'table');
        }

        $table = $shop->tables()
            ->where('is_active', true)
            ->when($token, fn ($q) => $q->where('qr_token', $token), fn ($q) => $q->whereKey($id))
            ->first();

        if (! $table) {
            throw new OrderingException('That table was not found. Please scan the code on your table again.', 'table');
        }

        return $table;
    }

    /** The public table URL encoded in its QR code. */
    public function url(Shop $shop, ShopTable $table): string
    {
        return rtrim(config('app.frontend_url'), '/')."/order/{$shop->initial}?table={$table->qr_token}";
    }
}
