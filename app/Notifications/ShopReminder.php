<?php

namespace App\Notifications;

use App\Models\Shop;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A friendly nudge to a shop owner: finish setup, trial ending, or a quiet shop. */
class ShopReminder extends Notification
{
    use Queueable;

    public function __construct(public Shop $shop, public string $kind, public ?string $replyTo = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = rtrim(config('app.frontend_url'), '/');
        $name = $this->shop->shop_name;
        $mail = (new MailMessage)->greeting("Hi {$notifiable->name},");

        $mail = match ($this->kind) {
            'setup' => $mail->subject("Finish setting up {$name}")
                ->line("{$name} is almost ready. A few more minutes and your customers can start ordering.")
                ->action('Finish setting up', $app.'/shop/setup'),
            'ending' => $mail->subject("Your KolekOder trial for {$name} ends soon")
                ->line('Your free trial ends '.($this->shop->trial_ends_at?->format('j M Y') ?? 'soon').'. Pick a plan to keep taking orders without a break.')
                ->action('Choose a plan', $app.'/shop/billing'),
            default => $mail->subject("We haven't seen an order at {$name} lately")
                ->line('Your shop has been quiet for a while. Share your QR code or menu link with a few regulars to get orders flowing again.')
                ->action('Open your shop', $app.'/shop'),
        };

        $mail = $mail->line('Reply to this email if you need a hand.');

        return $this->replyTo ? $mail->replyTo($this->replyTo) : $mail;
    }
}
