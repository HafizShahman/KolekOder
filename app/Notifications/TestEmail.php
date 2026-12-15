<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent from Admin › Settings to check the mail setup. */
class TestEmail extends Notification
{
    use Queueable;

    public function __construct(public ?string $replyTo = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('KolekOder test email')
            ->greeting("Hi {$notifiable->name},")
            ->line('This is a test. If you can read it, KolekOder can send email.');

        return $this->replyTo ? $mail->replyTo($this->replyTo) : $mail;
    }
}
