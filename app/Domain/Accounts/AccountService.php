<?php

namespace App\Domain\Accounts;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * A signed-in user's own profile and password (shop owners and customers).
 */
class AccountService
{
    public function updateProfile(User $user, string $name, string $email): User
    {
        $user->update(['name' => $name, 'email' => $email]);

        return $user->fresh();
    }

    /** @return bool false when the current password is wrong (nothing changes) */
    public function changePassword(User $user, string $current, string $new): bool
    {
        if (! Hash::check($current, $user->password)) {
            return false;
        }

        $user->update(['password' => Hash::make($new)]);

        return true;
    }
}
