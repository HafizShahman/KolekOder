<?php

namespace App\Http\Controllers\Customer;

use App\Domain\Orders\FavoriteOrderService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreFavoriteRequest;
use App\Http\Resources\FavoriteOrderResource;
use App\Models\FavoriteOrder;
use Illuminate\Http\Request;

class FavoriteOrderController extends Controller
{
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
