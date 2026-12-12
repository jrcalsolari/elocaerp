<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Organization\CompanyOnboardingService;
use App\Support\Auth\PostLoginRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(
        LoginRequest $request,
        PostLoginRedirect $redirect,
        CompanyOnboardingService $onboarding,
    ): RedirectResponse {
        $request->authenticate();

        $request->session()->regenerate();

        if (! $onboarding->shouldShowWizard($request->user()) && ! $onboarding->shouldShowPendingNotice($request->user())) {
            $request->session()->put('cockpit_voice_welcome', true);
        }

        return $redirect->intendedAfterPasswordLogin($request, $request->user());
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->forget('mfa_email_verified_at');

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
