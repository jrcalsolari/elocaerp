<?php

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * Funnels every point where a user needs to prove a TOTP code — fresh login or an
 * already-authenticated session (e.g. "remember me") that never verified it — through
 * the same Fortify-compatible challenge: stash login.id in session, log out, redirect to
 * two-factor.login. TwoFactorAuthenticatedSessionController::store() re-authenticates on
 * success and the bound TwoFactorLoginResponse sets the mfa_totp_verified_at session flag.
 */
class TotpChallenge
{
    public static function isRequiredFor(User $user, TenantMfaPolicy $policy): bool
    {
        if (! $policy->allowsTotp()) {
            return false;
        }

        if ($user->mfa_method !== TenantMfaPolicy::METHOD_TOTP) {
            return false;
        }

        return $user->two_factor_secret !== null
            && $user->two_factor_confirmed_at !== null
            && in_array(TwoFactorAuthenticatable::class, class_uses_recursive($user), true);
    }

    public static function begin(Request $request, User $user, bool $remember = false): RedirectResponse
    {
        $request->session()->put([
            'login.id' => $user->getKey(),
            'login.remember' => $remember,
        ]);

        auth()->logout();

        return redirect()->route('two-factor.login');
    }
}
