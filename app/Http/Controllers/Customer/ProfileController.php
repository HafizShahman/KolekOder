<?php

namespace App\Http\Controllers\Customer;

use App\Domain\Accounts\AccountService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdatePasswordRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Requests\Customer\UpdatePreferencesRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(private AccountService $accounts) {}

    public function apiShow(Request $request)
    {
        return response()->json(['user' => new UserResource($request->user())]);
    }

    public function apiUpdate(UpdateProfileRequest $request)
    {
        $user = $this->accounts->updateProfile($request->user(), $request->validated('name'), $request->validated('email'));

        return response()->json(['message' => 'Profile updated!', 'user' => new UserResource($user)]);
    }

    /** Phone, birthday (for the birthday treat) and which pushes to get. */
    public function apiUpdatePreferences(UpdatePreferencesRequest $request)
    {
        $user = $request->user();
        $data = $request->validated();

        if (array_key_exists('notifications', $data)) {
            $data['notification_prefs'] = array_merge($user->notificationPrefs(), array_intersect_key($data['notifications'], User::NOTIFICATION_DEFAULTS));
            unset($data['notifications']);
        }
        $user->update($data);

        return response()->json(['message' => 'Saved.', 'user' => new UserResource($user->fresh())]);
    }

    public function apiUpdatePassword(UpdatePasswordRequest $request)
    {
        $changed = $this->accounts->changePassword(
            $request->user(),
            $request->validated('current_password'),
            $request->validated('password'),
        );

        if (! $changed) {
            return response()->json([
                'message' => 'The provided password does not match our records.',
                'errors' => ['current_password' => ['The provided password does not match our records.']],
            ], 422);
        }

        return response()->json(['message' => 'Password updated successfully!']);
    }
}
