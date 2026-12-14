<?php

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    // No self-service account deletion: accounts are managed by the administrator (Phase 2 slice 1c).

    Route::post('settings/about', [ProfileController::class, 'about'])->name('profile.about');
    Route::put('settings/event-email', [ProfileController::class, 'eventEmail'])->name('profile.event-email');
    Route::get('settings/email/{user}/{hash}', [ProfileController::class, 'showEmail'])->whereNumber('user')->middleware('signed')->name('profile.email.confirm');
    Route::post('settings/email/{user}/{hash}', [ProfileController::class, 'confirmEmail'])->whereNumber('user')->middleware('signed')->name('profile.email.confirm.store');
    Route::delete('settings/email', [ProfileController::class, 'cancelEmail'])->name('profile.email.cancel');
    // Deletion is asked for here and carried out by the administrator.
    Route::post('settings/deletion', [ProfileController::class, 'askForDeletion'])->name('profile.deletion.store');
    Route::delete('settings/deletion', [ProfileController::class, 'withdrawDeletion'])->name('profile.deletion.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('settings/appearance', function () {
        return Inertia::render('settings/appearance');
    })->name('appearance');
});
