<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Auth\TenantMfaPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MfaTotpEnrollController extends Controller
{
    public function show(Request $request, TenantMfaPolicy $policy): Response|RedirectResponse
    {
        if ($request->user()?->mfa_method !== TenantMfaPolicy::METHOD_TOTP) {
            return redirect()->route('mfa.enrollment.show');
        }

        return Inertia::render('Auth/MfaTotpEnroll', [
            'confirmed' => $request->user()?->two_factor_confirmed_at !== null,
        ]);
    }
}
