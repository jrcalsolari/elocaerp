<?php

namespace App\Support\Auth;

use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;

/**
 * Replaces Fortify's default TwoFactorLoginResponse so a successful code/recovery-code
 * verification (TwoFactorAuthenticatedSessionController::store()) marks THIS session as
 * TOTP-verified. EnsureTenantMfaSatisfied checks this flag instead of "is TOTP enrolled",
 * mirroring the email-MFA branch's mfa_email_verified_at.
 */
class TotpTwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
    public function toResponse($request)
    {
        $request->session()->put('mfa_totp_verified_at', now()->timestamp);

        return $request->wantsJson()
            ? new JsonResponse('', 204)
            : redirect()->intended(route('dashboard', absolute: false));
    }
}
