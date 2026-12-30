<?php

use App\Http\Controllers\InvitationAcceptanceController;
use App\Http\Controllers\PasswordRecoveryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Security\ActiveSessionController;
use App\Http\Controllers\Security\BackupCodeRegenerationController;
use App\Http\Controllers\Security\BackupCodesController;
use App\Http\Controllers\Security\ChallengeController;
use App\Http\Controllers\Security\ChallengeMethodController;
use App\Http\Controllers\Security\EmailChallengeController;
use App\Http\Controllers\Security\LoginHistoryController;
use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

// The five doors below count their own attempts through BruteForceGate rather than route middleware: an inline
// throttle keys a guest by address alone, which lets one mailbox exhaust the recovery allowance of every student in
// a hostel and leaves a locked account locked for a minute after its owner finally typed the right password.
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->name('login.store');
    Route::get('/forgot-password', [PasswordRecoveryController::class, 'requestLink'])->name('password.request');
    Route::post('/forgot-password', [PasswordRecoveryController::class, 'send'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordRecoveryController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordRecoveryController::class, 'update'])->name('password.update');

    Route::get('/invitations/{invitation}/accept', [InvitationAcceptanceController::class, 'show'])
        ->whereUuid('invitation')->middleware('signed')->name('invitations.show');
    Route::post('/invitations/{invitation}/accept', [InvitationAcceptanceController::class, 'accept'])
        ->whereUuid('invitation')->middleware('signed')->name('invitations.accept');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    Route::prefix('profile')->controller(ProfileController::class)->name('profile.')->group(function (): void {
        Route::get('/', 'edit')->name('edit');
        Route::patch('/', 'update')->name('update');
    });

    Route::prefix('security')->name('security.')->group(function (): void {
        Route::prefix('challenge')->group(function (): void {
            Route::get('/', [ChallengeController::class, 'show'])->name('challenge');
            Route::post('/', [ChallengeController::class, 'verify'])->name('verify');
            Route::post('method', ChallengeMethodController::class)->name('challenge.method');
            Route::post('email-code', [EmailChallengeController::class, 'verify'])->name('challenge.email.verify');
            Route::post('email-code/send', [EmailChallengeController::class, 'send'])->name('challenge.email.send');
            Route::post('backup-code', [ChallengeController::class, 'verifyBackupCode'])->name('challenge.backup-code');
        });

        Route::prefix('backup-codes')->controller(BackupCodesController::class)->group(function (): void {
            Route::get('/', 'show')->name('backup-codes');
            Route::post('/', 'acknowledge')->name('backup-codes.acknowledge');
        });
        Route::post('backup-codes/regenerate', BackupCodeRegenerationController::class)->name('backup-codes.regenerate');

        Route::get('login-events', LoginHistoryController::class)->name('events');

        Route::prefix('sessions')->controller(ActiveSessionController::class)->group(function (): void {
            Route::delete('{session}', 'destroy')->whereUuid('session')->name('sessions.revoke');
        });
    });
});
