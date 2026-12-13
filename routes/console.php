<?php

use App\Domain\Notifications\WebPushCrypto;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('webpush:keys', function () {
    $keys = WebPushCrypto::generateVapidKeys();
    $this->line('VAPID_PUBLIC_KEY='.$keys['public']);
    $this->line('VAPID_PRIVATE_KEY='.$keys['private']);
    $this->line('VAPID_SUBJECT=mailto:you@example.com');
})->purpose('Generate a VAPID key pair for web push (add it to .env)');
