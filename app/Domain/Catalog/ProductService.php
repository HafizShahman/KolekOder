<?php

namespace App\Domain\Catalog;

use App\Models\Product;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * A shop's menu: products with their variants (e.g. Hot/Cold) and add-ons.
 */
class ProductService
{
    public function __construct(private ProductImage $images) {}

    /** Every product of the shop in menu order, with variants and add-ons. */
    public function forShop(Shop $shop): Collection
    {
        return Product::with(['variants', 'addons'])
            ->where('shop_id', $shop->id)
            ->orderBy('sort_order', 'asc')
            ->get();
    }

    /**
     * @param  array{name: string, price: numeric, category_id?: int|null, variants?: array, addons?: array}  $data
     */
    public function create(Shop $shop, array $data, ?UploadedFile $image = null): Product
    {
        return DB::transaction(function () use ($shop, $data, $image) {
            $product = Product::create(array_filter([
                'shop_id' => $shop->id,
                'category_id' => $data['category_id'] ?? null,
                'name' => $data['name'],
                'price' => $data['price'],
            ], fn ($v) => $v !== null));
            if ($image) {
                $product->forceFill(['image_path' => $this->images->store($product->id, $image)])->save();
            }

            foreach ($data['variants'] ?? [] as $v) {
                $product->variants()->create($this->variantAttributes($v));
            }
            foreach ($data['addons'] ?? [] as $a) {
                $product->addons()->create($this->addonAttributes($a));
            }

            return $product->load(['variants', 'addons']);
        });
    }

    /**
     * Update a product and sync its variants and add-ons to exactly the
     * given lists: rows with an id are updated, rows without one are
     * created, and any existing row left out is deleted.
     *
     * @param  array{name: string, price: numeric, category_id?: int|null, variants?: array|null, addons?: array|null}  $data
     */
    public function update(Product $product, array $data, ?UploadedFile $image = null): Product
    {
        return DB::transaction(function () use ($product, $data, $image) {
            $attributes = ['name' => $data['name'], 'price' => $data['price']];
            // Only touch the category when the request sends one (older clients don't).
            if (array_key_exists('category_id', $data)) {
                $attributes['category_id'] = $data['category_id'];
            }
            $oldImage = null;
            if ($image) {
                $oldImage = $product->image_path;
                $attributes['image_path'] = $this->images->store($product->id, $image);
            }
            $product->update($attributes);
            // The new file is saved; the replaced one goes once the change commits.
            DB::afterCommit(fn () => $this->images->delete($oldImage));

            $this->sync($product, 'variants', $data['variants'] ?? [], fn ($v) => $this->variantAttributes($v));
            $this->sync($product, 'addons', $data['addons'] ?? [], fn ($a) => $this->addonAttributes($a));

            return $product->load(['variants', 'addons']);
        });
    }

    public function toggleAvailability(Product $product): Product
    {
        $product->update(['is_available' => ! $product->is_available]);

        return $product->refresh();
    }

    /** @param  list<int>  $productIds  the shop's product ids in their new order */
    public function reorder(Shop $shop, array $productIds): void
    {
        DB::transaction(function () use ($shop, $productIds) {
            foreach (array_values($productIds) as $index => $id) {
                Product::where('id', $id)->where('shop_id', $shop->id)->update(['sort_order' => $index]);
            }
        });
    }

    public function delete(Product $product): void
    {
        $path = $product->image_path;
        $product->delete();
        $this->images->delete($path);
    }

    private function sync(Product $product, string $relation, array $rows, callable $attributes): void
    {
        $keep = collect($rows)->pluck('id')->filter()->all();
        $product->{$relation}()->whereNotIn('id', $keep)->delete();

        foreach ($rows as $row) {
            if (isset($row['id'])) {
                $product->{$relation}()->where('id', $row['id'])->update($attributes($row));
            } else {
                $product->{$relation}()->create($attributes($row));
            }
        }
    }

    private function variantAttributes(array $v): array
    {
        return [
            'name' => $v['name'],
            'price_modifier' => $v['price_modifier'] ?? 0,
            'is_default' => $v['is_default'] ?? false,
        ];
    }

    private function addonAttributes(array $a): array
    {
        return ['name' => $a['name'], 'price' => $a['price'] ?? 0];
    }
}
