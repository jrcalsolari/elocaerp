<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Models\UserMfaEmailCode;
use App\Notifications\MfaEmailCodeNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class MfaEmailCodeService
{
    private const TTL_MINUTES = 10;

    public function sendCode(User $user): void
    {
        $plain = (string) random_int(100000, 999999);

        UserMfaEmailCode::query()
            ->where('user_id', $user->getKey())
            ->whereNull('consumed_at')
            ->delete();

        UserMfaEmailCode::query()->create([
            'user_id' => $user->getKey(),
            'code_hash' => Hash::make($plain),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        Notification::send($user, new MfaEmailCodeNotification($plain, self::TTL_MINUTES));
    }

    public function verify(User $user, string $code): bool
    {
        $record = UserMfaEmailCode::query()
            ->where('user_id', $user->getKey())
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->latest('created_at')
            ->first();

        if ($record === null || ! Hash::check(trim($code), $record->code_hash)) {
            throw ValidationException::withMessages([
                'code' => 'Código inválido ou expirado.',
            ]);
        }

        $record->forceFill(['consumed_at' => now()])->save();

        return true;
    }
}
