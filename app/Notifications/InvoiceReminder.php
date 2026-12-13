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

    public function __construct(public Invoice $invoice, public SubscriptionState $state) {}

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

        return (new MailMessage)
            ->subject($overdue ? "Overdue: KolekOder invoice {$i->number}" : "KolekOder invoice {$i->number}: {$amount}")
            ->greeting("Hi {$notifiable->name},")
            ->line("Invoice {$i->number} for your {$i->plan?->name} plan is {$amount}, for {$i->period_start->format('j M')} to {$i->period_end->format('j M Y')}.")
            ->line($overdue
                ? 'Your plan has ended. Pay by '.$this->state->graceUntil?->format('j M').' to keep taking orders.'
                : 'Please pay by '.$i->due_at->format('j M Y').'.')
            ->action('Pay now', $url);
    }
}
