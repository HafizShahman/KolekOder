<?php

use Illuminate\Support\Facades\Broadcast;

/*
 * Authorise the shop owner to listen on their own private channel.
 * The authenticated user must own the shop whose ID is in the channel name.
 */
Broadcast::channel('shop.{shopId}', function ($user, $shopId) {
    return $user->shop && (int) $user->shop->id === (int) $shopId;
});

/*
 * A signed-in customer's own channel (e.g. "your code was used").
 */
Broadcast::channel('customer.{userId}', function ($user, $userId) {
    return (int) $user->id === (int) $userId;
});
