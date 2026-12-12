<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Notifications\TemporaryPasswordNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class TemporaryPasswordService
{
    public function issueAndNotify(User $user): void
    {
        $plain = Str::password(16, symbols: true);

        $user->forceFill([
            'password' => Hash::make($plain),
            'must_change_password' => true,
        ])->save();

        Notification::send($user, new TemporaryPasswordNotification($plain));
    }

    public function clearMustChange(User $user): void
    {
        $user->forceFill(['must_change_password' => false])->save();
    }
}
