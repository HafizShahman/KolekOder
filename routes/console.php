<?php

use App\Domain\Billing\SubscriptionService;
use App\Domain\Notifications\ClientEmailService;
use App\Domain\Notifications\WebPushCrypto;
use App\Domain\Orders\OrderService;
use App\Domain\Payments\PaymentService;
use App\Notifications\TestEmail;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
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

Artisan::command('clients:remind', function (ClientEmailService $emails) {
    $sent = $emails->runReminders();
    $this->info("Reminders sent: {$sent['setup']} finish setup, {$sent['ending']} trial ending, {$sent['quiet']} quiet shops.");
})->purpose('Email shop owners who need a nudge (setup, trial ending, quiet shop)');

Schedule::command('clients:remind')->dailyAt('09:00')->withoutOverlapping();

Artisan::command('mail:test {to}', function (string $to) {
    try {
        Notification::route('mail', $to)->notifyNow(new TestEmail);
        $this->info("Sent to {$to} using the ".config('mail.default').' mailer.');
    } catch (Throwable $e) {
        $this->error('Could not send: '.$e->getMessage());

        return 1;
    }
})->purpose('Send a test email to check the mail settings');
