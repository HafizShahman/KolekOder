<?php

namespace App\Notifications;

use App\Models\ShopStaff;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "You've been invited to join {shop} on KolekOder." */
class StaffInvitation extends Notification
{
    use Queueable;

    public function __construct(public ShopStaff $member, public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $shop = $this->member->shop->shop_name;

        return (new MailMessage)
            ->subject("You're invited to {$shop} on KolekOder")
            ->greeting("Hi {$notifiable->name},")
            ->line("{$shop} added you as {$this->member->role->label()}. Set a password to start.")
            ->action('Accept invite', $this->url)
            ->line('If you were not expecting this, you can ignore this email.');
    }
}
