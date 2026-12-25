<?php

namespace App\Domain\Billing;

use App\Domain\Audit\Audit;
use App\Domain\Payments\GatewayCredentials;
use App\Domain\Platform\PlatformSettings;
use App\Domain\Staff\StaffService;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Shop;
use App\Models\ShopSubscription;
use App\Models\ShopTable;
use App\Models\User;
use App\Notifications\InvoiceReminder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A shop's SaaS plan: the paid periods (shop_subscriptions), its state
 * (trial, active, grace, suspended), plan changes and invoices.
 */
class SubscriptionService
{
    public function __construct(private PlanLimits $limits) {}

    /**
     * A payment recorded by the system owner (bank transfer and the like).
     *
     * @param  array{amount: numeric, payment_date: string, valid_until: string, notes?: string|null}  $data
     */
    public function record(Shop $shop, array $data): ShopSubscription
    {
        return $shop->subscriptions()->create([
            'plan_id' => $shop->plan_id,
            'amount' => $data['amount'],
            'payment_date' => $data['payment_date'],
            'valid_until' => $data['valid_until'],
            'grace_until' => Carbon::parse($data['valid_until'])->addDays($this->graceDays()),
            'status' => 'active',
            'notes' => $data['notes'] ?? null,
        ]);
    }

    /** Payments for the shop, latest payment first. */
    public function history(Shop $shop): Collection
    {
        return $shop->subscriptions()->orderBy('payment_date', 'desc')->get();
    }

    public function state(Shop $shop): SubscriptionState
    {
        $plan = $shop->plan;
        if (! $plan) {
            return new SubscriptionState(SubscriptionState::NONE);
        }
        if ((float) $plan->price <= 0) {
            return new SubscriptionState(SubscriptionState::FREE);
        }

        $today = today();
        $latest = $shop->subscriptions()->orderByDesc('valid_until')->first();
        $paidThrough = $latest?->valid_until;
        $trial = $shop->trial_ends_at;

        if ($trial && $trial->gte($today) && (! $paidThrough || $paidThrough->lt($trial))) {
            return new SubscriptionState(SubscriptionState::TRIAL, $paidThrough, null, $trial);
        }
        if ($paidThrough && $paidThrough->gte($today)) {
            return new SubscriptionState(SubscriptionState::ACTIVE, $paidThrough, null, $trial);
        }

        // Grace counts from the end of the paid period, or of the trial.
        $ended = $paidThrough && (! $trial || $paidThrough->gte($trial)) ? $paidThrough : $trial;
        $grace = $latest?->grace_until && $latest->valid_until->eq($ended) ? $latest->grace_until : $ended?->copy()->addDays($this->graceDays());
        $extended = $shop->grace_extended_until;
        if ($extended && (! $grace || $extended->gt($grace))) {
            $grace = $extended;
        }

        return $grace && $grace->gte($today)
            ? new SubscriptionState(SubscriptionState::PAST_DUE, $paidThrough, $grace, $trial)
            : new SubscriptionState(SubscriptionState::SUSPENDED, $paidThrough, $grace, $trial);
    }

    /** Whether a plan invoice can be paid online (platform Billplz verified and switched on). */
    public function onlinePayment(): bool
    {
        return config('kolekoder.billing.online_payment') && GatewayCredentials::platform() !== null;
    }

    /** Who an owner emails to renew: the support address, else the system owner. */
    public function contactEmail(): ?string
    {
        return app(PlatformSettings::class)->get('support_email')
            ?: User::where('role', 'system_owner')->orderBy('id')->value('email');
    }

    /**
     * What a shop has to pay now: it is in grace, suspended, or its period or
     * trial ends within the invoice window. Null when nothing is due.
     *
     * @return array{plan: string, amount: float, due_date: string|null, invoice_number: string|null, contact_email: string|null, online_payment: bool}|null
     */
    public function renewalNotice(Shop $shop): ?array
    {
        $state = $this->state($shop);
        if (in_array($state->status, [SubscriptionState::NONE, SubscriptionState::FREE], true)) {
            return null;
        }

        $end = $this->periodEnd($shop);
        $overdue = in_array($state->status, [SubscriptionState::PAST_DUE, SubscriptionState::SUSPENDED], true);
        if (! $overdue && (! $end || $end->gt(today()->addDays(config('kolekoder.billing.invoice_days_before'))))) {
            return null;
        }

        $open = $shop->invoices()->with('plan:id,name')->where('status', Invoice::OPEN)->orderBy('period_start')->first();
        // A paused shop has no date left to meet, so none is shown.
        $due = match ($state->status) {
            SubscriptionState::PAST_DUE => $state->graceUntil,
            SubscriptionState::SUSPENDED => null,
            default => $end,
        };

        return [
            'plan' => $open?->plan?->name ?? $shop->plan->name,
            'amount' => (float) ($open?->amount ?? $shop->plan->price),
            'due_date' => $due?->toDateString(),
            'invoice_number' => $open?->number,
            'contact_email' => $this->contactEmail(),
            'online_payment' => $this->onlinePayment(),
        ];
    }

    /** The day the current paid period or trial ends (null: nothing to bill). */
    public function periodEnd(Shop $shop): ?Carbon
    {
        $paid = $shop->subscriptions()->max('valid_until');
        $ends = collect([$paid ? Carbon::parse($paid) : null, $shop->trial_ends_at])->filter()->max();

        return $ends ? Carbon::parse($ends)->startOfDay() : null;
    }

    /**
     * Put a shop on a plan. A first paid plan with trial days starts the
     * trial. A smaller plan is refused while the shop uses more than it allows.
     */
    public function changePlan(Shop $shop, Plan $plan, bool $startTrial = true): Shop
    {
        $this->assertFits($shop, $plan);
        $old = $shop->plan?->name ?? 'No plan';

        DB::transaction(function () use ($shop, $plan, $startTrial) {
            $first = ! $shop->plan_id && ! $shop->subscriptions()->exists();
            $shop->plan()->associate($plan);
            if ($first && $startTrial && $plan->trial_days > 0 && (float) $plan->price > 0) {
                $shop->trial_ends_at = today()->addDays($plan->trial_days);
            }
            $shop->save();

            // Open invoices were priced on the old plan.
            $shop->invoices()->where('status', Invoice::OPEN)->update(['status' => Invoice::VOID]);
        });

        if ($old !== $plan->name) {
            app(Audit::class)->record('updated plan', "{$old} → {$plan->name}".($shop->trial_ends_at?->isFuture() ? ' · trial until '.$shop->trial_ends_at->format('j M') : ''), $shop, $plan);
        }

        return $shop->fresh('plan');
    }

    /** Usage the plan's limits are checked against. */
    public function usage(Shop $shop): array
    {
        return [
            'staff_seats' => app(StaffService::class)->seatsUsed($shop),
            'tables' => ShopTable::where('shop_id', $shop->id)->where('is_active', true)->count(),
        ];
    }

    private function assertFits(Shop $shop, Plan $plan): void
    {
        $staff = $plan->limits['staff_seats'] ?? Plan::LIMITS['staff_seats'];
        $used = $this->usage($shop)['staff_seats'];
        if ($staff !== null && $used > $staff + 1) {
            throw ValidationException::withMessages(['plan' => "{$plan->name} has ".($staff ?: 'no')." staff seats. Turn off staff access first ({$used} people use the shop now)."]);
        }
        if (! ($plan->limits['tables'] ?? false) && $shop->tables_enabled) {
            throw ValidationException::withMessages(['plan' => "{$plan->name} has no table ordering. Turn off tables in Settings first."]);
        }
    }

    /**
     * Daily: issue the next invoice a week before a period ends, remind
     * before it is due and once in grace.
     *
     * @return array{issued: int, reminded: int}
     */
    public function runBilling(): array
    {
        $issued = 0;
        $reminded = 0;

        Shop::whereNotNull('plan_id')->where('is_active', true)->with(['plan', 'user'])->each(function (Shop $shop) use (&$issued, &$reminded) {
            if ((float) $shop->plan?->price <= 0) {
                return;
            }
            $end = $this->periodEnd($shop);
            if (! $end) {
                return;
            }

            $open = $shop->invoices()->where('status', Invoice::OPEN)->orderBy('period_start')->first();
            if (! $open && $end->lte(today()->addDays(config('kolekoder.billing.invoice_days_before')))) {
                $open = $this->issue($shop, $end->copy()->addDay());
                $issued++;
                $this->remind($shop, $open);

                return;
            }
            if (! $open) {
                return;
            }

            $daysLeft = (int) today()->diffInDays($open->due_at, false);
            $state = $this->state($shop)->status;
            $due = in_array($daysLeft, config('kolekoder.billing.remind_days_before'), true);
            $graceNotice = $state === SubscriptionState::PAST_DUE && (! $open->reminded_at || $open->reminded_at->lt($open->due_at));
            if (($due || $graceNotice) && ! $open->reminded_at?->isToday()) {
                $this->remind($shop, $open);
                $reminded++;
            }
        });

        return ['issued' => $issued, 'reminded' => $reminded];
    }

    public function issue(Shop $shop, Carbon $start): Invoice
    {
        $end = $start->copy()->addMonthsNoOverflow(config('kolekoder.billing.period_months'))->subDay();

        return DB::transaction(function () use ($shop, $start, $end) {
            $seq = Invoice::whereYear('issued_at', now()->year)->lockForUpdate()->count() + 1;

            return $shop->invoices()->create([
                'plan_id' => $shop->plan_id,
                'number' => sprintf('KO-%s-%05d', now()->format('Y'), $seq),
                'amount' => $shop->plan->price,
                'period_start' => $start,
                'period_end' => $end,
                'status' => Invoice::OPEN,
                'issued_at' => now(),
                'due_at' => $start->copy()->subDay(),
            ]);
        });
    }

    /** Paid (online or recorded): the period is added and the shop is active again. */
    public function markInvoicePaid(Invoice $invoice, ?string $note = null): ShopSubscription
    {
        return DB::transaction(function () use ($invoice, $note) {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->first();
            if ($locked->status === Invoice::PAID && $locked->subscription_id) {
                return ShopSubscription::findOrFail($locked->subscription_id);
            }

            // Paid late: the new period starts today, so the shop gets a full month.
            $start = $locked->period_start->lt(today()) && $this->state($locked->shop)->status === SubscriptionState::SUSPENDED ? today() : $locked->period_start;
            $end = $start->copy()->addMonthsNoOverflow(config('kolekoder.billing.period_months'))->subDay();

            $sub = $locked->shop->subscriptions()->create([
                'plan_id' => $locked->plan_id,
                'amount' => $locked->amount,
                'payment_date' => today(),
                'valid_until' => $end,
                'grace_until' => $end->copy()->addDays($this->graceDays()),
                'status' => 'active',
                'notes' => $note ?? "Invoice {$locked->number}",
            ]);
            $locked->update(['status' => Invoice::PAID, 'paid_at' => now(), 'subscription_id' => $sub->id, 'period_start' => $start, 'period_end' => $end]);
            $locked->shop->update(['grace_extended_until' => null]);
            app(Audit::class)->record('paid invoice', "{$locked->number} · RM ".number_format((float) $locked->amount, 2).' · paid through '.$end->format('j M Y').($note ? " · {$note}" : ''), $locked->shop_id, $locked);

            return $sub;
        });
    }

    /** Admin: more days before a shop that has not paid is suspended. */
    public function extendGrace(Shop $shop, int $days): SubscriptionState
    {
        $state = $this->state($shop);
        if (! in_array($state->status, [SubscriptionState::PAST_DUE, SubscriptionState::SUSPENDED], true)) {
            throw ValidationException::withMessages(['days' => 'Only a shop that is overdue or suspended can get more grace.']);
        }
        $from = $state->graceUntil && $state->graceUntil->gte(today()) ? $state->graceUntil : today();
        $shop->update(['grace_extended_until' => $from->copy()->addDays($days)]);
        app(Audit::class)->record('updated plan', "Grace extended by {$days} days, until ".$shop->grace_extended_until->format('j M Y'), $shop);

        return $this->state($shop->fresh());
    }

    /** Admin: email the owner about the open invoice now (one is issued if needed). */
    public function sendReminder(Shop $shop): Invoice
    {
        if (! $shop->plan || (float) $shop->plan->price <= 0) {
            throw ValidationException::withMessages(['shop' => 'This shop is not on a paid plan.']);
        }
        $open = $shop->invoices()->where('status', Invoice::OPEN)->orderBy('period_start')->first();
        if (! $open) {
            $end = $this->periodEnd($shop);
            $open = $this->issue($shop, $end && $end->gte(today()) ? $end->copy()->addDay() : today());
        }
        $this->remind($shop, $open);
        app(Audit::class)->record('updated plan', "Reminder sent for {$open->number}", $shop, $open);

        return $open;
    }

    private function remind(Shop $shop, Invoice $invoice): void
    {
        $shop->user?->notify(new InvoiceReminder($invoice, $this->state($shop), $this->onlinePayment(), $this->contactEmail()));
        $invoice->update(['reminded_at' => now()]);
    }

    private function graceDays(): int
    {
        return (int) config('kolekoder.billing.grace_days', 7);
    }
}
