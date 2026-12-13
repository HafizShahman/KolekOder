<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Support\Str;

/**
 * Password reset: the emailed link opens a small standalone form
 * (GET password/reset/{token}); the form and POST /api/reset-password
 * both land in reset().
 */
class ResetPasswordController extends Controller
{
    use ResetsPasswords;

    /** One password field in the app; a confirmation that is sent (older form) must still match. */
    protected function rules(): array
    {
        return [
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|min:8|max:255',
            'password_confirmation' => 'sometimes|same:password',
        ];
    }

    /** After a reset from the emailed form, go to the app's login page. */
    public function redirectTo(): string
    {
        return rtrim(config('app.frontend_url'), '/').'/login';
    }

    /**
     * Set the new password without starting a web session: the React app
     * signs in with an API token, so there is no server page to land on.
     */
    protected function resetPassword($user, $password): void
    {
        $this->setUserPassword($user, $password);
        $user->setRememberToken(Str::random(60));
        $user->save();

        event(new PasswordReset($user));
    }
}
