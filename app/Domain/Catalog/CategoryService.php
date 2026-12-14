<?php

namespace App\Domain\Catalog;

use App\Models\Category;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** A shop's menu categories, in tab order. */
class CategoryService
{
    public function forShop(Shop $shop): Collection
    {
        return Category::where('shop_id', $shop->id)
            ->withCount('products')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function create(Shop $shop, string $name): Category
    {
        $next = (int) Category::where('shop_id', $shop->id)->max('sort_order') + 1;

        return Category::create(['shop_id' => $shop->id, 'name' => $name, 'sort_order' => $next])
            ->loadCount('products');
    }

    public function rename(Category $category, string $name): Category
    {
        $category->update(['name' => $name]);

        return $category->loadCount('products');
    }

    /** Products in it become uncategorised. */
    public function delete(Category $category): void
    {
        $category->delete();
    }

    /** @param  list<int>  $categoryIds  the shop's category ids in their new order */
    public function reorder(Shop $shop, array $categoryIds): void
    {
        DB::transaction(function () use ($shop, $categoryIds) {
            foreach (array_values($categoryIds) as $index => $id) {
                Category::where('id', $id)->where('shop_id', $shop->id)->update(['sort_order' => $index]);
            }
        });
    }
}
