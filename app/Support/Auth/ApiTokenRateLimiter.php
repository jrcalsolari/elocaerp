<?php

namespace App\Support\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ApiTokenRateLimiter
{
    private const MAX_ATTEMPTS = 5;

    public static function ensureNotRateLimited(Request $request): void
    {
        $key = self::throttleKey($request);

        if (! RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return;
        }

        $seconds = RateLimiter::availableIn($key);

        throw ValidationException::withMessages([
            'email' => [trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ])],
        ]);
    }

    public static function hit(Request $request): void
    {
        RateLimiter::hit(self::throttleKey($request), 60);
    }

    public static function clear(Request $request): void
    {
        RateLimiter::clear(self::throttleKey($request));
    }

    private static function throttleKey(Request $request): string
    {
        $email = Str::transliterate(Str::lower((string) $request->input('email', '')));

        return 'api-token|'.$email.'|'.$request->ip();
    }
}
