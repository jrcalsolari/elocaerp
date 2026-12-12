<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\MfaEmailCodeService;
use App\Support\Auth\TenantMfaPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MfaEmailAuthController extends Controller
{
    public function enrollShow(Request $request, TenantMfaPolicy $policy): Response|RedirectResponse
    {
        if ($request->user()?->mfa_method !== TenantMfaPolicy::METHOD_EMAIL) {
            return redirect()->route('mfa.enrollment.show');
        }

        return Inertia::render('Auth/MfaEmailEnroll');
    }

    public function enrollSend(Request $request, MfaEmailCodeService $codes): RedirectResponse
    {
        $user = $request->user();
        $codes->sendCode($user);

        return back()->with('status', 'Código enviado para seu e-mail.');
    }

    public function enrollConfirm(Request $request, MfaEmailCodeService $codes): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $codes->verify($request->user(), $validated['code']);

        return redirect()->route('dashboard')->with('success', 'Autenticação por e-mail ativada.');
    }

    public function challengeShow(Request $request): Response|RedirectResponse
    {
        if ($request->user()?->mfa_method !== TenantMfaPolicy::METHOD_EMAIL) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/MfaEmailChallenge');
    }

    public function challengeSend(Request $request, MfaEmailCodeService $codes): RedirectResponse
    {
        $codes->sendCode($request->user());

        return back()->with('status', 'Código enviado para seu e-mail.');
    }

    public function challengeConfirm(Request $request, MfaEmailCodeService $codes): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $codes->verify($request->user(), $validated['code']);

        $request->session()->put('mfa_email_verified_at', now()->timestamp);

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
