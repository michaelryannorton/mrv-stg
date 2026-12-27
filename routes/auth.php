<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\SecondStepController;
use App\Http\Controllers\Auth\SignInLinkController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

// Public registration is intentionally not wired up. Phase 1 of the Community section is a single
// administrator account (see community/Community Events Calendar - Phase 1 Plan.md) — accounts are
// created directly, not self-registered. RegisteredUserController/register.tsx are left in the
// starter-kit scaffold unused rather than deleted, in case a future phase (editors/curators) wants
// an invite-based variant of this flow.
Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    // Signing in with an emailed link in place of a password.
    Route::post('login/link', [SignInLinkController::class, 'send'])->middleware('throttle:10,10')->name('login.link.send');
    Route::get('login/link/{token}', [SignInLinkController::class, 'show'])->middleware('throttle:30,1')->name('login.link.show');
    Route::post('login/link/{token}', [SignInLinkController::class, 'store'])->middleware('throttle:10,1')->name('login.link.store');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');

    // Invited curators and editors set their first password here (Phase 2 slice 1c).
    Route::get('invitation/{token}', [InvitationController::class, 'show'])
        ->name('invitation.show');

    Route::post('invitation', [InvitationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('invitation.store');
});

// The link in the email with a sign-in code. Open to a signed-out browser, which is told where to open it instead.
Route::get('two-step/link/{token}', [SecondStepController::class, 'link'])->middleware('throttle:30,1')->name('two-step.link');

Route::middleware('auth')->group(function () {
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

    // The second sign-in step for administrators and group leaders.
    Route::get('two-step', [SecondStepController::class, 'show'])->name('two-step.show');
    Route::post('two-step', [SecondStepController::class, 'store'])->middleware('throttle:10,1')->name('two-step.store');
    Route::post('two-step/resend', [SecondStepController::class, 'resend'])->middleware('throttle:3,10')->name('two-step.resend');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
