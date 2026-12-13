<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Domain\Orders\FavoriteOrderService;
use App\Http\Requests\Customer\StoreFavoriteRequest;
use App\Http\Resources\FavoriteOrderResource;
use App\Models\Customer;
use App\Models\FavoriteOrder;
use App\Models\Order;
use Illuminate\Http\Request;

class FavoriteOrderController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $customerIds = Customer::where('user_id', $user->id)->pluck('id');
        $favorites = FavoriteOrder::whereIn('customer_id', $customerIds)->latest()->get();
        return view('customer.favorites.index', compact('favorites'));
    }

    public function destroy(FavoriteOrder $favoriteOrder)
    {
        $user = auth()->user();
        $customerIds = Customer::where('user_id', $user->id)->pluck('id');
        abort_if(!$customerIds->contains($favoriteOrder->customer_id), 403);
        $favoriteOrder->delete();
        return back()->with('success', 'Favorite removed.');
    }

    public function apiIndex(Request $request, FavoriteOrderService $favorites)
    {
        return response()->json(['favorites' => FavoriteOrderResource::collection($favorites->forUser($request->user()))]);
    }

    public function apiStore(StoreFavoriteRequest $request, FavoriteOrderService $favorites)
    {
        $user = $request->user();

        if (! $favorites->hasCustomerProfile($user)) {
            return response()->json(['message' => 'No customer profile found.'], 422);
        }

        $favorite = $favorites->save($user, (int) $request->validated('order_id'), $request->validated('name'));

        if (! $favorite) {
            return response()->json(['message' => 'Order not found.'], 404);
        }

        return response()->json(['message' => 'Favorite saved.', 'favorite' => new FavoriteOrderResource($favorite)], 201);
    }

    public function apiDestroy(Request $request, FavoriteOrder $favorite, FavoriteOrderService $favorites)
    {
        if (! $favorites->belongsTo($request->user(), $favorite)) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $favorite->delete();

        return response()->json(['message' => 'Favorite removed.']);
    }
}
