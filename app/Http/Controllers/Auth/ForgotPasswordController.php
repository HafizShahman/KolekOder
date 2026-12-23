<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

/** Forgot password: emails a reset link (valid 60 minutes, config/auth.php). */
class ForgotPasswordController extends Controller
{
    use SendsPasswordResetEmails;

    /**
     * A mail server problem is written to the log and the person sees the
     * normal answer. Showing an error only for real accounts would tell a
     * stranger which emails are registered.
     */
    public function sendResetLinkEmail(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        try {
            $response = $this->broker()->sendResetLink($this->credentials($request));
        } catch (\Throwable $e) {
            report($e);
            $response = Password::RESET_LINK_SENT;
        }

        return $response === Password::RESET_LINK_SENT
            ? response()->json(['message' => trans($response)])
            : $this->sendResetLinkFailedResponse($request, $response);
    }

    /**
     * Unknown emails (and a second request within the throttle window) get
     * the same answer as a sent link, so the form can't be used to find out
     * who has an account.
     */
    protected function sendResetLinkFailedResponse(Request $request, $response): JsonResponse
    {
        return response()->json(['message' => trans('passwords.sent')]);
    }
}
