<?php

namespace App\Domain\Audit;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * "View as shop": a platform admin gets a short-lived token for the shop's
 * owner. The token's name carries the admin's id, so every request made
 * with it is logged under the admin (see the Impersonation middleware).
 */
class Impersonation
{
    public const PREFIX = 'impersonate:';

    public const MINUTES = 60;

    public function __construct(private Audit $audit) {}

    /** @return array{token: string, user: User, expires_at: Carbon} */
    public function start(User $admin, Shop $shop, ?string $reason = null): array
    {
        $owner = $shop->user;
        if (! $owner) {
            throw ValidationException::withMessages(['shop' => 'This shop has no owner account to view as.']);
        }

        $expires = now()->addMinutes(self::MINUTES);
        $token = $owner->createToken(self::PREFIX.$admin->id, ['*'], $expires)->plainTextToken;
        $this->audit->record('impersonate start', $reason ? trim($reason) : 'Viewing as shop', $shop, $shop, actor: $admin);

        return ['token' => $token, 'user' => $owner, 'expires_at' => $expires];
    }

    /** The admin behind the token the user is signed in with, if it is an impersonation token. */
    public function adminFor(?User $user): ?User
    {
        $token = $user?->currentAccessToken();
        if (! $token instanceof PersonalAccessToken || ! str_starts_with((string) $token->name, self::PREFIX)) {
            return null;
        }

        return User::where('role', 'system_owner')->find((int) substr($token->name, strlen(self::PREFIX)));
    }

    public function stop(User $user): bool
    {
        $admin = $this->adminFor($user);
        if (! $admin) {
            return false;
        }
        $this->audit->record('impersonate stop', 'Stopped viewing as shop', $user->shop, $user->shop);
        $user->currentAccessToken()->delete();

        return true;
    }
}
