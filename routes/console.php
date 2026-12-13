<?php

use App\Domain\Billing\SubscriptionService;
use App\Domain\Notifications\WebPushCrypto;
use App\Domain\Orders\OrderService;
use App\Domain\Payments\PaymentService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('webpush:keys', function () {
    $keys = WebPushCrypto::generateVapidKeys();
    $this->line('VAPID_PUBLIC_KEY='.$keys['public']);
    $this->line('VAPID_PRIVATE_KEY='.$keys['private']);
    $this->line('VAPID_SUBJECT=mailto:you@example.com');
})->purpose('Generate a VAPID key pair for web push (add it to .env)');

Artisan::command('payments:expire', function (PaymentService $payments, OrderService $orders) {
    $this->info($payments->expireStale($orders).' unpaid online orders cancelled.');
})->purpose('Cancel online orders that were not paid in time');

Schedule::command('payments:expire')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('billing:run', function (SubscriptionService $subscriptions) {
    $r = $subscriptions->runBilling();
    $this->info("{$r['issued']} invoices issued, {$r['reminded']} reminders sent.");
})->purpose('Issue plan invoices and send payment reminders');

Schedule::command('billing:run')->dailyAt('08:00')->withoutOverlapping();
