<?php

namespace App\Notifications;

use App\Models\Shop;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Welcome to KolekOder": what to do first, sent to a new shop owner. */
class WelcomeToKolekOder extends Notification
{
    use Queueable;

    public function __construct(public Shop $shop, public ?string $replyTo = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = rtrim(config('app.frontend_url'), '/');

        $mail = (new MailMessage)
            ->subject('Welcome to KolekOder, '.$this->shop->shop_name)
            ->greeting("Hi {$notifiable->name},")
            ->line("{$this->shop->shop_name} is set up on KolekOder. Here is how to start taking orders:")
            ->line('1. Add your menu and prices.')
            ->line('2. Print your QR codes and put them on your tables or counter.')
            ->line('3. Open the Orders screen and watch the first order arrive.')
            ->action('Open your shop', $app.'/shop')
            ->line('Reply to this email if you get stuck. We are glad to help.');

        return $this->replyTo ? $mail->replyTo($this->replyTo) : $mail;
    }
}
