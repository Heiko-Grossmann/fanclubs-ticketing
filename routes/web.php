<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\FanclubHomeController;
use App\Http\Controllers\FanclubRequestController;
use App\Http\Controllers\Platform\FanclubController;
use Illuminate\Support\Facades\Route;

/*
| Static routes first. Everything under /{fanclub} comes last; its slugs
| must not collide with Fanclub::RESERVED_SLUGS.
*/

Route::view('/', 'home')->name('home');

Route::get('/fanclub-anfragen', [FanclubRequestController::class, 'create'])->name('fanclub-request.create');
Route::post('/fanclub-anfragen', [FanclubRequestController::class, 'store'])
    ->middleware('throttle:fanclub-request')
    ->name('fanclub-request.store');

Route::middleware('auth')->prefix('zwei-faktor')->name('two-factor.')->group(function () {
    Route::get('/einrichten', [TwoFactorController::class, 'setup'])->name('setup');
    Route::post('/einrichten', [TwoFactorController::class, 'confirm'])->name('confirm');
    Route::get('/bestaetigen', [TwoFactorController::class, 'challenge'])->name('challenge');
    Route::post('/bestaetigen', [TwoFactorController::class, 'verifyChallenge'])->name('verify');
});

// Platform administration
Route::prefix('plattform')->name('platform.')->group(function () {
    Route::get('/anmelden', [LoginController::class, 'showEmailForm'])->name('login');
    Route::post('/anmelden', [LoginController::class, 'sendCode'])->name('login.send');
    Route::get('/anmelden/code', [LoginController::class, 'showCodeForm'])->name('login.code');
    Route::post('/anmelden/code', [LoginController::class, 'verifyCode'])->name('login.verify');
    Route::post('/abmelden', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

    Route::middleware(['auth', 'platform.admin', 'two-factor'])->group(function () {
        Route::get('/', [FanclubController::class, 'index'])->name('index');
        Route::get('/fanclubs/neu', [FanclubController::class, 'create'])->name('fanclubs.create');
        Route::post('/fanclubs', [FanclubController::class, 'store'])->name('fanclubs.store');
        Route::post('/fanclubs/{fanclub}/freischalten', [FanclubController::class, 'approve'])->name('fanclubs.approve');
        Route::patch('/fanclubs/{fanclub}/status', [FanclubController::class, 'updateStatus'])->name('fanclubs.status');
        Route::delete('/fanclubs/{fanclub}', [FanclubController::class, 'destroy'])->name('fanclubs.destroy');
    });
});

// Fanclub (tenant) routes
Route::prefix('{fanclub}')
    ->where(['fanclub' => '[a-z0-9]+(?:-[a-z0-9]+)*'])
    ->middleware('fanclub')
    ->name('fanclub.')
    ->group(function () {
        Route::get('/', [FanclubHomeController::class, 'show'])->name('home');
        Route::post('/mitgliedschaft', [FanclubHomeController::class, 'requestMembership'])->middleware('auth')->name('membership.request');

        Route::get('/anmelden', [LoginController::class, 'showEmailForm'])->name('login');
        Route::post('/anmelden', [LoginController::class, 'sendCode'])->name('login.send');
        Route::get('/anmelden/code', [LoginController::class, 'showCodeForm'])->name('login.code');
        Route::post('/anmelden/code', [LoginController::class, 'verifyCode'])->name('login.verify');
        Route::post('/abmelden', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

        Route::get('/registrieren', [RegistrationController::class, 'create'])->name('register');
        Route::post('/registrieren', [RegistrationController::class, 'store'])->name('register.store');

        Route::prefix('admin')
            ->middleware(['auth', 'fanclub.admin', 'two-factor'])
            ->name('admin.')
            ->group(function () {
                Route::get('/', DashboardController::class)->name('dashboard');
                Route::get('/mitglieder', [MemberController::class, 'index'])->name('members.index');
                Route::patch('/mitglieder/{membership}', [MemberController::class, 'update'])->name('members.update');
            });
    });
