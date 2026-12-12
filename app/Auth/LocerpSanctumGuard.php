<?php

namespace App\Auth;

use App\Models\Concerns\HasSanctumPersonalTokens;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Laravel\Sanctum\Events\TokenAuthenticated;
use Laravel\Sanctum\Guard as BaseSanctumGuard;
use Laravel\Sanctum\HasApiTokens as SanctumHasApiTokens;
use Laravel\Sanctum\Sanctum;
use Laravel\Sanctum\TransientToken;

class LocerpSanctumGuard extends BaseSanctumGuard
{
    public function __invoke(Request $request)
    {
        foreach (Arr::wrap(config('sanctum.guard', 'web')) as $guard) {
            if ($user = $this->auth->guard($guard)->user()) {
                if (! $this->supportsTokens($user)) {
                    return $user;
                }

                if (in_array(HasSanctumPersonalTokens::class, class_uses_recursive($user), true)) {
                    return $user->withSanctumAccessToken(new TransientToken);
                }

                return $user->withAccessToken(new TransientToken);
            }
        }

        if ($token = $this->getTokenFromRequest($request)) {
            $model = Sanctum::$personalAccessTokenModel;

            $accessToken = $model::findToken($token);

            if (! $this->isValidAccessToken($accessToken) ||
                ! $this->supportsTokens($accessToken->tokenable)) {
                return;
            }

            $tokenable = $accessToken->tokenable;

            if (in_array(HasSanctumPersonalTokens::class, class_uses_recursive($tokenable), true)) {
                $tokenable->withSanctumAccessToken($accessToken);
            } else {
                $tokenable = $tokenable->withAccessToken($accessToken);
            }

            event(new TokenAuthenticated($accessToken));

            if ($this->trackLastUsedAt) {
                $this->updateLastUsedAt($accessToken);
            }

            return $tokenable;
        }
    }

    protected function supportsTokens($tokenable = null): bool
    {
        if ($tokenable === null) {
            return false;
        }

        $traits = class_uses_recursive($tokenable);

        return in_array(SanctumHasApiTokens::class, $traits, true)
            || in_array(HasSanctumPersonalTokens::class, $traits, true);
    }
}
