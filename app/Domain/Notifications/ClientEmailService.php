<?php

namespace App\Domain\Notifications;

use App\Domain\Platform\PlatformSettings;
use App\Models\ClientEmail;
use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use App\Notifications\ShopReminder;
use App\Notifications\WelcomeToKolekOder;
use Illuminate\Support\Facades\Log;

/**
 * Welcome and reminder emails to shop owners. The system owner sends them by
 * hand (Admin › Shop); the daily cron sends reminders on its own when the
 * platform setting allows it. Every send is written to client_emails.
 */
class ClientEmailService
{
    public const TYPES = ['welcome', 'setup', 'ending', 'quiet'];

    /** A cron reminder of one kind is not repeated within this many days. */
    private const REPEAT_DAYS = 7;

    /** ...and a shop gets at most this many cron reminders of one kind. */
    private const MAX_CRON = 3;

    public function __construct(private PlatformSettings $settings) {}

    public function send(Shop $shop, string $type, string $trigger, ?User $by = null): void
    {
        abort_unless(in_array($type, self::TYPES, true), 422, 'Unknown email type.');
        $owner = $shop->user;
        abort_unless($owner?->email, 422, 'This shop has no owner email.');

        $replyTo = $this->settings->get('support_email');
        $owner->notify($type === 'welcome' ? new WelcomeToKolekOder($shop, $replyTo) : new ShopReminder($shop, $type, $replyTo));

        ClientEmail::create(['shop_id' => $shop->id, 'type' => $type, 'trigger' => $trigger, 'sent_by' => $by?->id]);
    }

    /** Sign-up welcome. Never lets a mail problem stop someone signing up. */
    public function welcomeNewShop(Shop $shop): void
    {
        if (! $this->settings->get('welcome_email')) {
            return;
        }

        try {
            $this->send($shop, 'welcome', 'signup');
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** What the daily cron does. Returns how many were sent, by type. */
    public function runReminders(): array
    {
        $sent = ['setup' => 0, 'ending' => 0, 'quiet' => 0];
        $s = $this->settings->all();

        if (! $s['reminders']) {
            return $sent;
        }

        foreach (Shop::with('user')->where('is_active', true)->cursor() as $shop) {
            foreach ($this->due($shop, $s) as $type) {
                try {
                    $this->send($shop, $type, 'cron');
                    $sent[$type]++;
                } catch (\Throwable $e) {
                    Log::warning("Reminder {$type} for shop {$shop->id} failed: ".$e->getMessage());
                }
            }
        }

        return $sent;
    }

    /** Which reminders this shop is due today. */
    public function due(Shop $shop, array $s): array
    {
        $due = [];

        if (! $shop->onboarded_at && $shop->created_at->lte(now()->subDays((int) $s['setup_after_days']))) {
            $due[] = 'setup';
        }

        if ($shop->trial_ends_at && $shop->trial_ends_at->isBetween(today(), today()->addDays((int) $s['trial_ending_days']))) {
            $due[] = 'ending';
        }

        if ($shop->onboarded_at && $shop->created_at->lte(now()->subDays((int) $s['quiet_after_days']))
            && ! Order::where('shop_id', $shop->id)->where('created_at', '>=', now()->subDays((int) $s['quiet_after_days']))->exists()) {
            $due[] = 'quiet';
        }

        return array_values(array_filter($due, fn ($type) => $this->allowed($shop, $type)));
    }

    private function allowed(Shop $shop, string $type): bool
    {
        $cron = ClientEmail::where('shop_id', $shop->id)->where('type', $type)->where('trigger', 'cron');

        return (clone $cron)->count() < self::MAX_CRON
            && ! (clone $cron)->where('created_at', '>=', now()->subDays(self::REPEAT_DAYS))->exists();
    }

    public function history(Shop $shop, int $limit = 20): array
    {
        return ClientEmail::with('sender:id,name')->where('shop_id', $shop->id)->latest('id')->limit($limit)->get()
            ->map(fn ($e) => ['id' => $e->id, 'type' => $e->type, 'trigger' => $e->trigger, 'by' => $e->sender?->name, 'at' => $e->created_at])
            ->all();
    }
}
