<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Catalog\CategoryService;
use App\Domain\Catalog\StockService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\CategoryRequest;
use App\Http\Requests\Shop\ReorderCategoriesRequest;
use App\Http\Requests\Shop\UpdateStockRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use App\Http\Resources\ProductVariantResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;

/** Menu categories, sold-out flags and stock counts. */
class CatalogController extends Controller
{
    public function __construct(private CategoryService $categories, private StockService $stock) {}

    public function categories(Request $request)
    {
        return response()->json(['categories' => CategoryResource::collection($this->categories->forShop($request->user()->shop))]);
    }

    public function storeCategory(CategoryRequest $request)
    {
        $category = $this->categories->create($request->user()->shop, $request->validated('name'));

        return response()->json(['message' => "Category '{$category->name}' added.", 'category' => new CategoryResource($category)], 201);
    }

    public function updateCategory(CategoryRequest $request, Category $category)
    {
        $this->authorize('update', $category);
        $category = $this->categories->rename($category, $request->validated('name'));

        return response()->json(['message' => 'Category renamed.', 'category' => new CategoryResource($category)]);
    }

    public function destroyCategory(Category $category)
    {
        $this->authorize('delete', $category);
        $this->categories->delete($category);

        return response()->json(['message' => "{$category->name} deleted."]);
    }

    public function reorderCategories(ReorderCategoriesRequest $request)
    {
        $this->categories->reorder($request->user()->shop, $request->validated('category_ids'));

        return response()->json(['message' => 'Categories order updated.']);
    }

    public function updateStock(UpdateStockRequest $request, Product $product)
    {
        $data = $request->validated();

        if (array_key_exists('stock_qty', $data) || array_key_exists('low_stock_threshold', $data)) {
            $product = $this->stock->setStock(
                $product,
                array_key_exists('stock_qty', $data) ? $data['stock_qty'] : $product->stock_qty,
                array_key_exists('low_stock_threshold', $data) ? $data['low_stock_threshold'] : $product->low_stock_threshold,
            );
        }
        if (array_key_exists('is_sold_out', $data)) {
            $product = $this->stock->setSoldOut($product, (bool) $data['is_sold_out']);
        }

        return response()->json(['message' => "{$product->name} updated.", 'product' => new ProductResource($product->load(['variants', 'addons']))]);
    }

    public function updateVariantSoldOut(Request $request, Product $product, ProductVariant $variant)
    {
        $this->authorize('update', $product);
        abort_unless($variant->product_id === $product->id, 404);
        $soldOut = $request->validate(['is_sold_out' => 'required|boolean'])['is_sold_out'];

        $variant = $this->stock->setVariantSoldOut($variant, (bool) $soldOut);

        return response()->json(['message' => "{$product->name} ({$variant->name}) updated.", 'variant' => new ProductVariantResource($variant)]);
    }

    public function lowStock(Request $request)
    {
        return response()->json(['products' => ProductResource::collection($this->stock->lowStock($request->user()->shop))]);
    }
}
