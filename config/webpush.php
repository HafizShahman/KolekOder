<?php

/*
 * Web push (VAPID). Generate a key pair once with `php artisan webpush:keys`
 * and put it in .env. Without keys, push is off and nothing is sent.
 */
return [
    'public_key' => env('VAPID_PUBLIC_KEY'),
    'private_key' => env('VAPID_PRIVATE_KEY'),
    // Who the push services can contact about this sender: a mailto: or https: URL.
    'subject' => env('VAPID_SUBJECT', env('APP_URL')),
    'ttl' => 60 * 60 * 24,
];
