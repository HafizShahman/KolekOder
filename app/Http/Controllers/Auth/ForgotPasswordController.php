<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Forgot password: emails a reset link (valid 60 minutes, config/auth.php). */
class ForgotPasswordController extends Controller
{
    use SendsPasswordResetEmails;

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
