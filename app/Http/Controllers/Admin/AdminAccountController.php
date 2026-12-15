<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Accounts\AccountService;
use App\Domain\Platform\PlatformSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdatePasswordRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Notifications\TestEmail;
use Illuminate\Http\Request;

/** Admin › Profile and Settings (the system owner's own account and the platform switches). */
class AdminAccountController extends Controller
{
    public function __construct(private AccountService $accounts, private PlatformSettings $settings) {}

    public function profile(Request $request)
    {
        return response()->json(['user' => new UserResource($request->user()), 'phone' => $request->user()->phone]);
    }

    public function updateProfile(UpdateProfileRequest $request)
    {
        $phone = $request->validate(['phone' => 'nullable|string|max:30']);
        $user = $this->accounts->updateProfile($request->user(), $request->validated('name'), $request->validated('email'));
        if (array_key_exists('phone', $phone)) {
            $user->update(['phone' => $phone['phone']]);
        }

        return response()->json(['message' => 'Profile saved.', 'user' => new UserResource($user->fresh()), 'phone' => $user->fresh()->phone]);
    }

    public function updatePassword(UpdatePasswordRequest $request)
    {
        if (! $this->accounts->changePassword($request->user(), $request->validated('current_password'), $request->validated('password'))) {
            return response()->json(['message' => 'The current password is not right.', 'errors' => ['current_password' => ['The current password is not right.']]], 422);
        }

        return response()->json(['message' => 'Password changed.']);
    }

    public function settings()
    {
        return response()->json(['settings' => $this->settings->all(), 'mail' => $this->mailStatus()]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'support_email' => 'nullable|email|max:120',
            'welcome_email' => 'boolean',
            'reminders' => 'boolean',
            'setup_after_days' => 'integer|min:1|max:30',
            'trial_ending_days' => 'integer|min:1|max:30',
            'quiet_after_days' => 'integer|min:3|max:90',
        ]);

        return response()->json(['message' => 'Settings saved.', 'settings' => $this->settings->update($data), 'mail' => $this->mailStatus()]);
    }

    /** Sends a test email to the signed-in admin so a wrong mail setup shows up here, not on a customer. */
    public function testEmail(Request $request)
    {
        try {
            $request->user()->notifyNow(new TestEmail($this->settings->get('support_email')));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'The email could not be sent: '.$e->getMessage()], 422);
        }

        return response()->json(['message' => 'Test email sent to '.$request->user()->email.'.']);
    }

    /** What the server will use to send email. Never includes the password. */
    private function mailStatus(): array
    {
        $mailer = config('mail.default');

        return [
            'mailer' => $mailer,
            'host' => $mailer === 'smtp' ? config('mail.mailers.smtp.host') : null,
            'from' => config('mail.from.address'),
            'sends' => ! in_array($mailer, ['log', 'array'], true),
        ];
    }
}
