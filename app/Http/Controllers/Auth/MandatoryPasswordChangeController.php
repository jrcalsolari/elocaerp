<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TemporaryPasswordService;
use App\Support\Auth\PostLoginRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class MandatoryPasswordChangeController extends Controller
{
    public function edit(Request $request): Response|RedirectResponse
    {
        if (! $request->user()?->must_change_password) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/MandatoryPasswordChange');
    }

    public function update(Request $request, TemporaryPasswordService $passwords, PostLoginRedirect $redirect): RedirectResponse
    {
        $user = $request->user();

        if ($user === null || ! $user->must_change_password) {
            return redirect()->route('dashboard');
        }

        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ])->save();

        $passwords->clearMustChange($user);

        return $redirect->intendedAfterPasswordLogin($request, $user->fresh());
    }
}
