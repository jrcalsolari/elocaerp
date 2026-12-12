<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\IssueTokenRequest;
use App\Models\Sanctum\PersonalAccessToken;
use App\Models\User;
use App\Services\Auth\SanctumTokenService;
use App\Support\Auth\ApiTokenRateLimiter;
use App\Support\Auth\TenantMfaPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

class TokenController extends Controller
{
    public function store(IssueTokenRequest $request, SanctumTokenService $tokens): JsonResponse
    {
        ApiTokenRateLimiter::ensureNotRateLimited($request);

        if (! tenancy()->initialized) {
            throw ValidationException::withMessages([
                'email' => ['Emita o token pelo endereço da empresa (ex.: demo.'.config('tenancy.tenant_domain_suffix', 'localhost').').'],
            ]);
        }

        $user = User::query()->where('email', $request->validated('email'))->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            ApiTokenRateLimiter::hit($request);

            throw ValidationException::withMessages([
                'email' => ['Credenciais inválidas.'],
            ]);
        }

        if (! $user->canAccessTenant(tenant())) {
            ApiTokenRateLimiter::hit($request);

            throw ValidationException::withMessages([
                'email' => ['Você não tem acesso a esta empresa.'],
            ]);
        }

        if (! $user->isMaster()) {
            $this->ensureMfaSatisfied($request, $user);
        }

        ApiTokenRateLimiter::clear($request);

        $appKind = strtolower((string) $request->header('X-LocERP-Field-App', 'technician'));
        $abilities = $appKind === 'manager' ? ['manager-mobile'] : ['field-mobile'];

        $accessToken = $tokens->issue($user, $request->validated('device_name'), $abilities, now()->addDays(7));

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $accessToken->plainTextToken,
        ], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $token = $request->user()->sanctumAccessToken;

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(null, 204);
    }

    private function ensureMfaSatisfied(Request $request, User $user): void
    {
        if (! app(TenantMfaPolicy::class)->requiresMfa()) {
            return;
        }

        if ($user->usesEmailMfa()) {
            ApiTokenRateLimiter::hit($request);

            throw ValidationException::withMessages([
                'email' => ['Esta conta usa autenticação por e-mail. Gere o token pela tela Perfil > Tokens de API, após entrar no painel web.'],
            ]);
        }

        if (! $user->usesTotpMfa()) {
            ApiTokenRateLimiter::hit($request);

            throw ValidationException::withMessages([
                'email' => ['Configure a autenticação em duas etapas pelo painel web antes de emitir um token de API.'],
            ]);
        }

        $code = (string) $request->validated('mfa_code');

        if ($code === '' || ! app(TwoFactorAuthenticationProvider::class)->verify(
            Fortify::currentEncrypter()->decrypt($user->two_factor_secret),
            $code,
        )) {
            ApiTokenRateLimiter::hit($request);

            throw ValidationException::withMessages([
                'mfa_code' => ['Código de autenticação inválido ou ausente.'],
            ]);
        }
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
        ]);
    }
}
