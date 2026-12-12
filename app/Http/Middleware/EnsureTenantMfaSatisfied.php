<?php

namespace App\Http\Middleware;

use App\Support\Auth\TenantMfaPolicy;
use App\Support\Auth\TotpChallenge;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantMfaSatisfied
{
    /**
     * @var list<string>
     */
    private array $except = [
        'mandatory-password.*',
        'mfa.*',
        'two-factor.*',
        'logout',
        'password.*',
        'verification.*',
        'profile.edit',
        'profile.update',
        'profile.notification-preferences.update',
        'profile.destroy',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $policy = app(TenantMfaPolicy::class);

        if ($user === null || $user->must_change_password) {
            return $next($request);
        }

        if (! tenancy()->initialized || ! $policy->requiresMfa()) {
            return $next($request);
        }

        if ($user->isMaster()) {
            return $next($request);
        }

        // Bearer tokens (mobile/PDV/profile) aren't gated by this session-level check —
        // their MFA requirement is enforced at issuance time (TokenController::store).
        // Only a stateful (cookie-session) request carries a TransientToken here
        // (set by LocerpSanctumGuard via withSanctumAccessToken()).
        $token = $user->sanctumAccessToken ?? null;

        if ($token !== null && ! $token instanceof TransientToken) {
            return $next($request);
        }

        foreach ($this->except as $pattern) {
            if ($request->routeIs($pattern)) {
                return $next($request);
            }
        }

        $method = $user->mfa_method;

        if ($method === TenantMfaPolicy::METHOD_TOTP && $user->usesTotpMfa()) {
            if ($request->session()->has('mfa_totp_verified_at')) {
                return $next($request);
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                abort(403, 'Autenticação multifator pendente.');
            }

            return TotpChallenge::begin($request, $user);
        }

        if ($method === TenantMfaPolicy::METHOD_EMAIL) {
            if ($request->session()->has('mfa_email_verified_at')) {
                return $next($request);
            }

            return $this->blocked($request, 'mfa.email-challenge.show');
        }

        return $this->blocked($request, 'mfa.enrollment.show');
    }

    private function blocked(Request $request, string $routeName): Response
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            abort(403, 'Autenticação multifator pendente.');
        }

        return redirect()->route($routeName);
    }
}
