<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Auth\TenantMfaPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MfaEnrollmentController extends Controller
{
    public function show(Request $request, TenantMfaPolicy $policy): Response|RedirectResponse
    {
        if (! tenancy()->initialized || ! $policy->requiresMfa()) {
            return redirect()->route('dashboard');
        }

        $methods = $policy->enabledMethods();

        return Inertia::render('Auth/MfaEnrollment', [
            'methods' => $methods,
            'selectedMethod' => $request->user()?->mfa_method,
        ]);
    }

    public function choose(Request $request, TenantMfaPolicy $policy): RedirectResponse
    {
        $validated = $request->validate([
            'method' => ['required', 'string', 'in:email,totp'],
        ]);

        $method = $validated['method'];

        if ($method === TenantMfaPolicy::METHOD_EMAIL && ! $policy->allowsEmail()) {
            abort(403);
        }

        if ($method === TenantMfaPolicy::METHOD_TOTP && ! $policy->allowsTotp()) {
            abort(403);
        }

        $user = $request->user();
        $user->forceFill(['mfa_method' => $method])->save();

        if ($method === TenantMfaPolicy::METHOD_EMAIL) {
            return redirect()->route('mfa.email-enroll.show');
        }

        return redirect()->route('mfa.totp-enroll.show');
    }
}
