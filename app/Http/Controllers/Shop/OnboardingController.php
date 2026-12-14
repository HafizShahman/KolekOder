<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** New shop set-up: the wizard is shown until the owner finishes it. */
class OnboardingController extends Controller
{
    public function finish(Request $request)
    {
        $shop = $request->user()->shop;
        $shop->onboarded_at ??= now();
        $shop->save();

        return response()->json(['message' => 'Your shop is set up.', 'onboarded_at' => $shop->onboarded_at]);
    }
}
