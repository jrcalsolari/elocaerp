<?php

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PostLoginRedirect
{
    public function __construct(private readonly TenantMfaPolicy $policy) {}

    public function intendedAfterPasswordLogin(Request $request, User $user): RedirectResponse
    {
        if ($user->must_change_password) {
            return redirect()->route('mandatory-password.edit');
        }

        if (tenancy()->initialized && $this->policy->requiresMfa() && ! $user->isMaster()) {
            if (TotpChallenge::isRequiredFor($user, $this->policy)) {
                return TotpChallenge::begin($request, $user, $request->boolean('remember'));
            }

            if ($user->mfa_method === TenantMfaPolicy::METHOD_EMAIL) {
                return redirect()->route('mfa.email-challenge.show');
            }

            if ($user->mfa_method === null) {
                return redirect()->route('mfa.enrollment.show');
            }
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
