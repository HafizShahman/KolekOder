<?php

namespace App\Domain\Staff;

use App\Domain\Billing\PlanLimits;
use App\Models\Order;
use App\Models\Shop;
use App\Models\ShopStaff;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Shop staff: invite by email, change role, turn access off and on.
 * Owners are never changed here. Seats count active and invited members.
 */
class StaffService
{
    /** Seats (owner included) from the shop's plan; null = unlimited. */
    public function seatLimit(Shop $shop): ?int
    {
        return app(PlanLimits::class)->seats($shop);
    }

    public function seatsUsed(Shop $shop): int
    {
        return $shop->staff()->whereIn('status', [ShopStaff::ACTIVE, ShopStaff::INVITED])->count();
    }

    /**
     * Members with last activity (newest token use) and orders handled in
     * the last 30 days. Owner first, then by role, then name.
     */
    public function forShop(Shop $shop): Collection
    {
        $members = $shop->staff()->with('user')->get();
        $userIds = $members->pluck('user_id');

        $lastActive = DB::table('personal_access_tokens')
            ->where('tokenable_type', User::class)
            ->whereIn('tokenable_id', $userIds)
            ->groupBy('tokenable_id')
            ->pluck(DB::raw('max(last_used_at)'), 'tokenable_id');

        $handled = Order::where('shop_id', $shop->id)
            ->whereIn('handled_by', $userIds)
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy('handled_by')
            ->pluck(DB::raw('count(*)'), 'handled_by');

        $order = array_flip(array_map(fn (ShopRole $r) => $r->value, ShopRole::cases()));

        return $members
            ->each(function (ShopStaff $m) use ($lastActive, $handled) {
                $m->setAttribute('last_active_at', $lastActive[$m->user_id] ?? null);
                $m->setAttribute('orders_handled_30d', (int) ($handled[$m->user_id] ?? 0));
            })
            ->sortBy(fn (ShopStaff $m) => sprintf('%d-%s', $order[$m->role->value], mb_strtolower($m->user->name)))
            ->values();
    }

    /** @return array{member: ShopStaff, url: string} */
    public function invite(Shop $shop, string $name, string $email, ShopRole $role): array
    {
        $this->assertAssignable($role);
        $this->assertSeatFree($shop);

        $member = DB::transaction(function () use ($shop, $name, $email, $role) {
            $user = User::where('email', $email)->first();

            if ($user) {
                if ($user->role !== 'shop') {
                    throw new StaffException('This email is used by a customer account. Use another email for staff.');
                }
                if ($user->membership()->exists()) {
                    throw new StaffException('This person already works at a shop on KolekOder.');
                }
            } else {
                // No usable password until they accept the invite.
                $user = User::create(['name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(40)), 'role' => 'shop']);
            }

            return ShopStaff::create([
                'shop_id' => $shop->id,
                'user_id' => $user->id,
                'role' => $role,
                'status' => ShopStaff::INVITED,
                'invite_token' => Str::random(48),
                'invited_at' => now(),
            ]);
        });

        return ['member' => $member->load('user'), 'url' => $this->sendInvite($member)];
    }

    /** New link, new email. Returns the link. */
    public function resendInvite(ShopStaff $member): string
    {
        if ($member->status !== ShopStaff::INVITED) {
            throw new StaffException('Only pending invites can be sent again.', 'member');
        }
        $member->update(['invite_token' => Str::random(48), 'invited_at' => now()]);

        return $this->sendInvite($member);
    }

    public function changeRole(ShopStaff $member, ShopRole $role): ShopStaff
    {
        $this->assertNotOwner($member);
        $this->assertAssignable($role);
        $member->update(['role' => $role]);

        return $member;
    }

    /** Turn access off: tokens are revoked, a pending invite stops working. */
    public function deactivate(ShopStaff $member): ShopStaff
    {
        $this->assertNotOwner($member);
        DB::transaction(function () use ($member) {
            $member->update(['status' => ShopStaff::INACTIVE, 'invite_token' => null]);
            $member->user->tokens()->delete();
        });

        return $member;
    }

    public function reactivate(ShopStaff $member): ShopStaff
    {
        $this->assertNotOwner($member);
        if ($member->status !== ShopStaff::INACTIVE) {
            return $member;
        }
        $this->assertSeatFree($member->shop);
        // Someone who never accepted needs a fresh invite instead.
        $member->joined_at
            ? $member->update(['status' => ShopStaff::ACTIVE])
            : $member->update(['status' => ShopStaff::INVITED, 'invite_token' => Str::random(48), 'invited_at' => now()]);

        if ($member->status === ShopStaff::INVITED) {
            $this->sendInvite($member);
        }

        return $member;
    }

    public function findInvite(string $token): ?ShopStaff
    {
        return ShopStaff::with(['shop', 'user'])
            ->where('invite_token', $token)
            ->where('status', ShopStaff::INVITED)
            ->where('invited_at', '>=', now()->subDays(7))
            ->first();
    }

    /** Set name and password, join the shop. */
    public function acceptInvite(ShopStaff $member, string $name, string $password): User
    {
        return DB::transaction(function () use ($member, $name, $password) {
            $member->user->update(['name' => $name, 'password' => Hash::make($password), 'email_verified_at' => $member->user->email_verified_at ?? now()]);
            $member->update(['status' => ShopStaff::ACTIVE, 'invite_token' => null, 'joined_at' => now()]);

            return $member->user->fresh();
        });
    }

    public function inviteUrl(ShopStaff $member): string
    {
        return rtrim(config('app.frontend_url'), '/').'/invite/'.$member->invite_token;
    }

    private function sendInvite(ShopStaff $member): string
    {
        $url = $this->inviteUrl($member);
        $member->user->notify(new StaffInvitation($member, $url));

        return $url;
    }

    private function assertSeatFree(Shop $shop): void
    {
        $limit = $this->seatLimit($shop);
        if ($limit !== null && $this->seatsUsed($shop) >= $limit) {
            throw new StaffException($limit <= 1
                ? 'Your plan is for the owner only. Upgrade in Billing to add staff.'
                : "All {$limit} staff seats are in use. Turn someone's access off first, or upgrade in Billing.");
        }
    }

    private function assertNotOwner(ShopStaff $member): void
    {
        if ($member->role === ShopRole::Owner) {
            throw new StaffException("The owner can't be changed or removed.", 'member');
        }
    }

    private function assertAssignable(ShopRole $role): void
    {
        if (! in_array($role, ShopRole::assignable(), true)) {
            throw new StaffException('Choose manager, cashier or kitchen.', 'role');
        }
    }
}
