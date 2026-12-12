<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\MandatoryPasswordChangeController;
use App\Http\Controllers\Auth\MfaEmailAuthController;
use App\Http\Controllers\Auth\MfaEnrollmentController;
use App\Http\Controllers\Auth\MfaTotpEnrollController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;

Route::middleware('guest')->group(function () {
    Route::get('logout', fn () => redirect()->route('login'))
        ->name('logout.redirect');

    // GET counterpart to Fortify's own 'two-factor.login.store' (already registered by the
    // package regardless of config/fortify.php's 'views' flag). Without this named route,
    // PostLoginRedirect::beginTotpChallenge() logs the user out then throws
    // RouteNotFoundException trying to redirect here — TOTP-enrolled users could never
    // complete login. Renders the existing Inertia page via Fortify::twoFactorChallengeView()
    // (already bound in FortifyServiceProvider).
    Route::get('two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'create'])
        ->name('two-factor.login');

    Route::match(['get', 'post'], 'register', function () {
        return Inertia::render('Auth/Register')
            ->toResponse(request())
            ->setStatusCode(404);
    });

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::get('mandatory-password', [MandatoryPasswordChangeController::class, 'edit'])
        ->name('mandatory-password.edit');
    Route::post('mandatory-password', [MandatoryPasswordChangeController::class, 'update'])
        ->name('mandatory-password.update');

    Route::get('mfa/enrollment', [MfaEnrollmentController::class, 'show'])
        ->name('mfa.enrollment.show');
    Route::post('mfa/enrollment', [MfaEnrollmentController::class, 'choose'])
        ->name('mfa.enrollment.choose');

    Route::get('mfa/email/enroll', [MfaEmailAuthController::class, 'enrollShow'])
        ->name('mfa.email-enroll.show');
    Route::post('mfa/email/enroll/send', [MfaEmailAuthController::class, 'enrollSend'])
        ->middleware('throttle:5,1')
        ->name('mfa.email-enroll.send');
    Route::post('mfa/email/enroll/confirm', [MfaEmailAuthController::class, 'enrollConfirm'])
        ->middleware('throttle:5,1')
        ->name('mfa.email-enroll.confirm');

    Route::get('mfa/email/challenge', [MfaEmailAuthController::class, 'challengeShow'])
        ->name('mfa.email-challenge.show');
    Route::post('mfa/email/challenge/send', [MfaEmailAuthController::class, 'challengeSend'])
        ->middleware('throttle:5,1')
        ->name('mfa.email-challenge.send');
    Route::post('mfa/email/challenge/confirm', [MfaEmailAuthController::class, 'challengeConfirm'])
        ->middleware('throttle:5,1')
        ->name('mfa.email-challenge.confirm');

    Route::get('mfa/totp/enroll', [MfaTotpEnrollController::class, 'show'])
        ->name('mfa.totp-enroll.show');
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
