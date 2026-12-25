<?php

namespace App\Notifications;

use App\Domain\Billing\SubscriptionState;
use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Your KolekOder invoice is ready / due / overdue." */
class InvoiceReminder extends Notification
{
    use Queueable;

    public function __construct(
        public Invoice $invoice,
        public SubscriptionState $state,
        public bool $onlinePayment = false,
        public ?string $contactEmail = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $i = $this->invoice;
        $amount = 'RM '.number_format((float) $i->amount, 2);
        $url = rtrim(config('app.frontend_url'), '/').'/shop/billing';
        $overdue = $this->state->status === SubscriptionState::PAST_DUE;

        $mail = (new MailMessage)
            ->subject($overdue ? "Overdue: KolekOder invoice {$i->number}" : "KolekOder invoice {$i->number}: {$amount}")
            ->greeting("Hi {$notifiable->name},")
            ->line("Invoice {$i->number} for your {$i->plan?->name} plan is {$amount}, for {$i->period_start->format('j M')} to {$i->period_end->format('j M Y')}.")
            ->line(match ($this->state->status) {
                SubscriptionState::PAST_DUE => 'Your plan has ended. Pay by '.$this->state->graceUntil?->format('j M').' to keep taking orders.',
                SubscriptionState::SUSPENDED => 'Your plan has ended and your shop is paused until it is renewed.',
                default => 'Please pay by '.$i->due_at->format('j M Y').'.',
            });

        if ($this->onlinePayment) {
            return $mail->action('Pay now', $url);
        }
        if (! $this->contactEmail) {
            return $mail->line('To renew, contact your KolekOder admin.')->action('Open billing', $url);
        }

        $subject = rawurlencode("Renew {$i->plan?->name} plan: {$i->number}");

        return $mail
            ->line("Online payment is not available yet. To renew, email the admin at {$this->contactEmail} and quote {$i->number}.")
            ->action('Email the admin', "mailto:{$this->contactEmail}?subject={$subject}")
            ->replyTo($this->contactEmail);
    }
}
