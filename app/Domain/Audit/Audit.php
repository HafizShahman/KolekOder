<?php

namespace App\Domain\Audit;

use App\Models\AuditLog;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Who changed what, across all shops: price and stock changes, refunds,
 * stamps, staff, promos, plans, payments set-up, sign-ins and "View as shop".
 *
 * The actor is the signed-in user; with no user (scheduler, webhooks) it is
 * "System". While a platform admin views as a shop, the entry is in the
 * admin's name and on_behalf_of names the shop user.
 */
class Audit
{
    public const ACTIONS = [
        'login', 'impersonate start', 'impersonate stop',
        'created item', 'updated item', 'deleted item',
        'cancelled order', 'refund order',
        'adjusted stamps',
        'invited staff', 'updated staff', 'removed staff',
        'created promo', 'updated promo', 'deleted promo',
        'updated plan', 'paid invoice', 'updated payments', 'updated shop',
    ];

    /** Set while an impersonation token is in use (see Impersonation). */
    private ?User $impersonator = null;

    private bool $muted = false;

    public function impersonatedBy(?User $admin): void
    {
        $this->impersonator = $admin;
    }

    public function impersonator(): ?User
    {
        return $this->impersonator;
    }

    /** Run without logging (seeders, bulk jobs). */
    public function quietly(callable $fn): mixed
    {
        $was = $this->muted;
        $this->muted = true;
        try {
            return $fn();
        } finally {
            $this->muted = $was;
        }
    }

    public function record(string $action, string $summary, Shop|int|null $shop = null, ?Model $subject = null, array $meta = [], ?User $actor = null): ?AuditLog
    {
        if ($this->muted) {
            return null;
        }

        $user = $actor ?? Auth::user();
        $admin = $this->impersonator;
        $person = $admin ?? $user;

        return AuditLog::create([
            'shop_id' => $shop instanceof Shop ? $shop->id : $shop,
            'actor_id' => $person?->id,
            'actor_name' => $person?->name ?? 'System',
            'actor_role' => $person ? $this->roleOf($person) : 'Billing',
            'on_behalf_of' => $admin ? $user?->id : null,
            'action' => $action,
            'summary' => mb_substr($summary, 0, 500),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'meta' => $meta ?: null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    private function roleOf(User $user): string
    {
        return match ($user->role) {
            'system_owner' => 'Platform admin',
            'shop' => $user->membership?->role?->label() ?? 'Owner',
            default => 'Customer',
        };
    }
}
