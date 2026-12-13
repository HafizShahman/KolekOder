<?php

namespace App\Http\Controllers;

use App\Domain\Notifications\PushService;
use Illuminate\Http\Request;

/** Browser push subscriptions for the signed-in user. */
class PushController extends Controller
{
    public function __construct(private PushService $push) {}

    /** The VAPID public key the browser subscribes with (null: push is off). */
    public function key()
    {
        return response()->json(['enabled' => $this->push->enabled(), 'public_key' => $this->push->publicKey()]);
    }

    public function subscribe(Request $request)
    {
        $data = $request->validate([
            'endpoint' => 'required|url:https|max:2000',
            'keys.p256dh' => 'required|string|max:120',
            'keys.auth' => 'required|string|max:40',
        ]);
        $this->push->subscribe($request->user(), $data, $request->userAgent());

        return response()->json(['message' => 'Notifications are on for this device.'], 201);
    }

    public function unsubscribe(Request $request)
    {
        $data = $request->validate(['endpoint' => 'required|string|max:2000']);
        $this->push->unsubscribe($request->user(), $data['endpoint']);

        return response()->json(['message' => 'Notifications are off for this device.']);
    }
}
