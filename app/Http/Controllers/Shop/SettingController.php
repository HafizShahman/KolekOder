<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Accounts\AccountService;
use App\Domain\Catalog\CategoryService;
use App\Domain\Catalog\ProductService;
use App\Domain\Catalog\ShopSettingsService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdatePasswordRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Requests\Shop\ReorderProductsRequest;
use App\Http\Requests\Shop\StoreProductRequest;
use App\Http\Requests\Shop\UpdateProductRequest;
use App\Http\Requests\Shop\UpdateShopColorsRequest;
use App\Http\Requests\Shop\UpdateShopSettingsRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use App\Http\Resources\ShopResource;
use App\Http\Resources\UserResource;
use App\Models\Product;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function __construct(
        private ProductService $products,
        private ShopSettingsService $settings,
        private AccountService $accounts,
        private CategoryService $categories,
    ) {}

    // ─── Legacy Blade pages (removed in #3) ──────────────────────

    public function apiIndex(Request $request)
    {
        return response()->json(['shop' => new ShopResource($request->user()->shop)]);
    }

    public function apiUpdateShop(UpdateShopSettingsRequest $request)
    {
        $shop = $this->settings->updateDetails(
            $request->user()->shop,
            $request->safe()->except(['shop_logo', 'notification_sound']),
            $request->file('shop_logo'),
            $request->file('notification_sound'),
        );

        return response()->json(['message' => 'Shop details updated!', 'shop' => new ShopResource($shop)]);
    }

    public function apiUpdateColor(UpdateShopColorsRequest $request)
    {
        $shop = $this->settings->updateColors(
            $request->user()->shop,
            $request->validated('primary_color'),
            $request->validated('secondary_color'),
            $request->validated('theme'),
        );

        return response()->json(['message' => 'Color settings updated!', 'shop' => new ShopResource($shop)]);
    }

    // ─── API: products ───────────────────────────────────────────

    public function apiProducts(Request $request)
    {
        $shop = $request->user()->shop;

        return response()->json([
            'products' => ProductResource::collection($this->products->forShop($shop)),
            'categories' => CategoryResource::collection($this->categories->forShop($shop)),
            'shop' => new ShopResource($shop),
        ]);
    }

    public function apiStoreProduct(StoreProductRequest $request)
    {
        $product = $this->products->create($request->user()->shop, $request->safe()->except('image'), $request->file('image'));

        return response()->json(['message' => "Product '{$product->name}' added!", 'product' => new ProductResource($product)], 201);
    }

    public function apiUpdateProduct(UpdateProductRequest $request, Product $product)
    {
        $product = $this->products->update($product, $request->safe()->except('image'), $request->file('image'));

        return response()->json(['message' => "Product '{$product->name}' updated!", 'product' => new ProductResource($product)], 200);
    }

    public function apiToggleProduct(Product $product)
    {
        $this->authorize('update', $product);
        $product = $this->products->toggleAvailability($product);

        return response()->json([
            'message' => "{$product->name} ".($product->is_available ? 'enabled' : 'disabled').'.',
            'product' => new ProductResource($product),
        ]);
    }

    public function apiDestroyProduct(Product $product)
    {
        $this->authorize('delete', $product);
        $this->products->delete($product);

        return response()->json(['message' => "{$product->name} deleted."]);
    }

    public function apiUpdateProductsOrder(ReorderProductsRequest $request)
    {
        $this->products->reorder($request->user()->shop, $request->validated('product_ids'));

        return response()->json(['message' => 'Products order updated!']);
    }

    // ─── API: owner account ──────────────────────────────────────

    public function apiUserSettings(Request $request)
    {
        $user = $request->user()->load('shop');
        // Exclude large base64 blobs from the shop to keep the response lean
        $user->shop?->makeHidden(['shop_logo', 'notification_sound']);

        return response()->json(['user' => new UserResource($user)]);
    }

    public function apiUpdateUser(UpdateProfileRequest $request)
    {
        $user = $this->accounts->updateProfile($request->user(), $request->validated('name'), $request->validated('email'));

        return response()->json(['message' => 'Profile updated!', 'user' => new UserResource($user)]);
    }

    public function apiUpdatePassword(UpdatePasswordRequest $request)
    {
        $changed = $this->accounts->changePassword(
            $request->user(),
            $request->validated('current_password'),
            $request->validated('password'),
        );

        if (! $changed) {
            return response()->json(['message' => 'The provided password does not match our records.'], 422);
        }

        return response()->json(['message' => 'Password updated successfully!']);
    }
}
