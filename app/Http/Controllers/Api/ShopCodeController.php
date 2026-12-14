<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Shop sign-up: is a menu link code (/order/{code}) free? Says nothing else about the shop. */
class ShopCodeController extends Controller
{
    public function available(Request $request): JsonResponse
    {
        $code = trim((string) $request->query('code'));

        if ($code === '' || strlen($code) > 10 || ! preg_match('/^[A-Za-z0-9_-]+$/', $code)) {
            return response()->json(['code' => $code, 'available' => false, 'reason' => 'invalid']);
        }

        $taken = Shop::whereRaw('LOWER(initial) = ?', [strtolower($code)])->exists();

        return response()->json(['code' => $code, 'available' => ! $taken, 'reason' => $taken ? 'taken' : null]);
    }
}
