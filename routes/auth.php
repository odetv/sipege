<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\StaffAccountSetupController;
use App\Http\Controllers\Auth\TwoFactorAuthenticationController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    Route::post('register', [RegisteredUserController::class, 'store']);

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.store');

    Route::get('two-factor-challenge', [TwoFactorAuthenticationController::class, 'createChallenge'])
        ->name('two-factor.login');

    Route::post('two-factor-challenge', [TwoFactorAuthenticationController::class, 'verifyChallenge'])
        ->middleware('throttle:6,1')
        ->name('two-factor.login.store');
});

// Verifikasi email via signed URL dapat diakses langsung oleh pengguna (baik sudah login maupun belum)
Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

// Halaman buat kata sandi pertama kali untuk akun staf (Pengawas Gizi / Pengawas Keuangan)
Route::get('aktivasi-akun/{user}', [StaffAccountSetupController::class, 'show'])
    ->whereNumber('user')
    ->middleware('throttle:20,1')
    ->name('staff.password.setup');
Route::post('aktivasi-akun/{user}', [StaffAccountSetupController::class, 'store'])
    ->whereNumber('user')
    ->middleware('throttle:12,1')
    ->name('staff.password.store');

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware('throttle:6,1');

    Route::put('password', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.update');

    Route::post('profil/two-factor/prepare', [TwoFactorAuthenticationController::class, 'prepare'])
        ->middleware('throttle:10,1')
        ->name('profile.two-factor.prepare');
    Route::post('profil/two-factor/enable', [TwoFactorAuthenticationController::class, 'enable'])
        ->middleware('throttle:10,1')
        ->name('profile.two-factor.enable');
    Route::post('profil/two-factor/recovery-codes', [TwoFactorAuthenticationController::class, 'regenerateRecoveryCodes'])
        ->middleware('throttle:6,1')
        ->name('profile.two-factor.recovery-codes');
    Route::delete('profil/two-factor', [TwoFactorAuthenticationController::class, 'disable'])
        ->middleware('throttle:6,1')
        ->name('profile.two-factor.disable');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
