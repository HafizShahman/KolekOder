<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Accounts\AccountService;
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
    ) {
    }

    // ─── Legacy Blade pages (removed in #3) ──────────────────────

    public function index()
    {
        $shop = auth()->user()->shop;
        return view('shop.settings.index', compact('shop'));
    }

    public function updateShop(Request $request)
    {
        $shop = auth()->user()->shop;

        $request->validate([
            'shop_name' => 'required|string|max:255',
            'initial' => 'nullable|string|max:10|alpha_dash',
            'shop_address' => 'nullable|string|max:500',
            'shop_logo' => 'nullable|image|max:512',
            'day_start_time' => ['nullable', 'string', 'regex:/^([01][0-9]|2[0-3]):[0-5][0-9]$/'],
            'redemption_threshold' => 'nullable|integer|min:1|max:9999',
            'redemption_reward' => 'nullable|string|max:255',
            'operation_hours' => 'nullable|string',
            'notification_sound' => 'nullable|file|mimes:mp3,wav,ogg,m4a,aac|max:2048',
        ]);

        $data = $request->only('shop_name', 'initial', 'shop_address', 'day_start_time', 'redemption_threshold', 'redemption_reward');

        if ($request->has('operation_hours')) {
            $data['operation_hours'] = json_decode($request->input('operation_hours'), true);
        }

        if ($request->hasFile('shop_logo')) {
            $file = $request->file('shop_logo');
            $mime = $file->getMimeType();
            $fileContent = file_get_contents($file->getRealPath());
            $data['shop_logo'] = 'data:' . $mime . ';base64,' . base64_encode($fileContent);
        }

        if ($request->hasFile('notification_sound')) {
            $file = $request->file('notification_sound');
            $mime = $file->getMimeType();
            $fileContent = file_get_contents($file->getRealPath());
            $data['notification_sound'] = 'data:' . $mime . ';base64,' . base64_encode($fileContent);
        }

        $shop->update($data);
        return back()->with('success', 'Shop details updated!');
    }

    public function updateColor(Request $request)
    {
        $shop = auth()->user()->shop;

        $request->validate([
            'primary_color' => 'required|string|max:7',
            'secondary_color' => 'nullable|string|max:7',
            'theme' => 'nullable|string|in:light,dark,system',
        ]);

        $shop->update([
            'color_setting' => [
                'primary' => $request->primary_color,
                'secondary' => $request->secondary_color,
                'theme' => $request->theme ?? 'light',
            ]
        ]);

        return back()->with('success', 'Color settings updated!');
    }

    public function products()
    {
        $shop = auth()->user()->shop;
        $products = Product::with(['variants', 'addons'])->where('shop_id', $shop->id)->orderBy('sort_order')->orderBy('name')->get();
        return view('shop.settings.products', compact('products', 'shop'));
    }

    public function storeProduct(Request $request)
    {
        $shop = auth()->user()->shop;

        $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'variants' => 'nullable|array',
            'variants.*.name' => 'required|string|max:50',
            'variants.*.price_modifier' => 'nullable|numeric',
            'addons' => 'nullable|array',
            'addons.*.name' => 'required|string|max:100',
            'addons.*.price' => 'nullable|numeric|min:0',
        ]);

        $product = Product::create([
            'shop_id' => $shop->id,
            'name' => $request->name,
            'price' => $request->price,
        ]);

        if ($request->filled('variants')) {
            foreach ($request->variants as $v) {
                $product->variants()->create([
                    'name' => $v['name'],
                    'price_modifier' => $v['price_modifier'] ?? 0,
                ]);
            }
        }

        if ($request->filled('addons')) {
            foreach ($request->addons as $a) {
                $product->addons()->create([
                    'name' => $a['name'],
                    'price' => $a['price'] ?? 0,
                ]);
            }
        }

        return back()->with('success', "Product '{$product->name}' added!");
    }

    public function toggleProduct(Product $product)
    {
        $shop = auth()->user()->shop;
        abort_if($product->shop_id !== $shop->id, 403);
        $product->update(['is_available' => !$product->is_available]);
        $product->refresh();
        return back()->with('success', "{$product->name} " . ($product->is_available ? 'enabled' : 'disabled') . '.');
    }

    public function destroyProduct(Product $product)
    {
        $shop = auth()->user()->shop;
        abort_if($product->shop_id !== $shop->id, 403);
        $product->delete();
        return back()->with('success', "{$product->name} deleted.");
    }

    public function userSettings()
    {
        return view('shop.settings.user');
    }

    public function updateUser(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . auth()->id(),
        ]);

        auth()->user()->update($request->only('name', 'email'));
        return back()->with('success', 'Profile updated!');
    }

    // ─── API: shop details ───────────────────────────────────────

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
            'message' => "{$product->name} " . ($product->is_available ? 'enabled' : 'disabled') . '.',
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
