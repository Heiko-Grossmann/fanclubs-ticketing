<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\MemberListController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\TripController as AdminTripController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\FanclubHomeController;
use App\Http\Controllers\FanclubLogoController;
use App\Http\Controllers\FanclubRequestController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\LogoUploadController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\Platform\FanclubAdminController;
use App\Http\Controllers\Platform\FanclubController;
use App\Http\Controllers\Platform\SupportController;
use App\Http\Controllers\Platform\SupportTeamController;
use App\Http\Controllers\SupportRequestController;
use App\Http\Controllers\TreasuryController;
use App\Http\Controllers\TripController;
use Illuminate\Support\Facades\Route;

/*
| Static routes first. Everything under /{fanclub} comes last; its slugs
| must not collide with Fanclub::RESERVED_SLUGS.
*/

Route::view('/', 'home')->name('home');
Route::view('/impressum', 'legal.imprint')->name('imprint');
Route::view('/datenschutz', 'legal.privacy')->name('privacy');
Route::get('/hilfe', HelpController::class)->name('help');

Route::get('/fanclub-anfragen', [FanclubRequestController::class, 'create'])->name('fanclub-request.create');
Route::post('/fanclub-anfragen', [FanclubRequestController::class, 'store'])
    ->middleware('throttle:fanclub-request')
    ->name('fanclub-request.store');

Route::middleware('auth')->group(function () {
    Route::get('/konto', [AccountController::class, 'show'])->name('account');
    Route::post('/konto/abmelden-ueberall', [AccountController::class, 'logoutOtherDevices'])->name('account.logout-others');
    Route::get('/support', [SupportRequestController::class, 'create'])->name('support-request.create');
    Route::post('/support', [SupportRequestController::class, 'store'])->middleware('throttle:support-request')->name('support-request.store');
});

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
        Route::get('/fanclubs/{fanclub}', [FanclubController::class, 'show'])->name('fanclubs.show');
        Route::get('/fanclubs/{fanclub}/bearbeiten', [FanclubController::class, 'edit'])->name('fanclubs.edit');
        Route::put('/fanclubs/{fanclub}', [FanclubController::class, 'update'])->name('fanclubs.update');
        Route::post('/fanclubs/{fanclub}/admins', [FanclubAdminController::class, 'store'])->name('fanclubs.admins.store');
        Route::delete('/fanclubs/{fanclub}/admins/{user}', [FanclubAdminController::class, 'destroy'])->whereNumber('user')->name('fanclubs.admins.destroy');
        Route::post('/fanclubs/{fanclub}/admins/{user}/zwei-faktor', [FanclubAdminController::class, 'resetTwoFactor'])->whereNumber('user')->name('fanclubs.admins.reset-two-factor');
        Route::post('/fanclubs/{fanclub}/freischalten', [FanclubController::class, 'approve'])->name('fanclubs.approve');
        Route::patch('/fanclubs/{fanclub}/status', [FanclubController::class, 'updateStatus'])->name('fanclubs.status');
        Route::delete('/fanclubs/{fanclub}', [FanclubController::class, 'destroy'])->name('fanclubs.destroy');
        Route::delete('/fanclubs/{fanclub}/endgueltig', [FanclubController::class, 'purge'])->name('fanclubs.purge');
        Route::post('/fanclubs/{fanclub}/logo', [LogoUploadController::class, 'storeForPlatform'])->name('fanclubs.logo.store');
        Route::delete('/fanclubs/{fanclub}/logo', [LogoUploadController::class, 'destroyForPlatform'])->name('fanclubs.logo.destroy');
        Route::post('/support/team', [SupportTeamController::class, 'store'])->name('support.team.store');
        Route::delete('/support/team/{user}', [SupportTeamController::class, 'destroy'])->whereNumber('user')->name('support.team.destroy');
        Route::post('/support/team/{user}/zwei-faktor', [SupportTeamController::class, 'resetTwoFactor'])->whereNumber('user')->name('support.team.reset-two-factor');
    });

    // Support sessions: platform admins and support users
    Route::middleware(['auth', 'platform.support', 'two-factor'])->group(function () {
        Route::get('/support', [SupportController::class, 'index'])->name('support.index');
        Route::post('/support/sitzungen', [SupportController::class, 'start'])->name('support.start');
        Route::post('/support/sitzungen/beenden', [SupportController::class, 'end'])->name('support.end');
    });
});

// Fanclub (tenant) routes
Route::prefix('{fanclub}')
    ->where(['fanclub' => '[a-z0-9]+(?:-[a-z0-9]+)*'])
    ->middleware('fanclub')
    ->name('fanclub.')
    ->group(function () {
        Route::get('/', [FanclubHomeController::class, 'show'])->name('home');
        Route::view('/datenschutz', 'legal.privacy')->name('privacy');
        Route::get('/logo/{version}.png', [FanclubLogoController::class, 'show'])->where('version', '[a-f0-9]{12}')->name('logo');
        Route::post('/mitgliedschaft', [FanclubHomeController::class, 'requestMembership'])->middleware('auth')->name('membership.request');
        Route::get('/konto', [AccountController::class, 'show'])->middleware('auth')->name('account');
        Route::post('/konto/abmelden-ueberall', [AccountController::class, 'logoutOtherDevices'])->middleware('auth')->name('account.logout-others');
        Route::get('/hilfe', HelpController::class)->name('help');
        Route::get('/support', [SupportRequestController::class, 'create'])->middleware('auth')->name('support-request.create');
        Route::post('/support', [SupportRequestController::class, 'store'])->middleware(['auth', 'throttle:support-request'])->name('support-request.store');

        Route::get('/anmelden', [LoginController::class, 'showEmailForm'])->name('login');
        Route::post('/anmelden', [LoginController::class, 'sendCode'])->name('login.send');
        Route::get('/anmelden/code', [LoginController::class, 'showCodeForm'])->name('login.code');
        Route::post('/anmelden/code', [LoginController::class, 'verifyCode'])->name('login.verify');
        Route::post('/abmelden', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

        Route::get('/registrieren', [RegistrationController::class, 'create'])->name('register');
        Route::post('/registrieren', [RegistrationController::class, 'store'])->name('register.store');

        Route::middleware(['auth', 'fanclub.member'])->whereNumber(['trip', 'item'])->group(function () {
            Route::get('/fahrten/{trip}', [TripController::class, 'show'])->name('trips.show');
            Route::get('/fahrten/{trip}/plaetze', [TripController::class, 'availability'])
                ->middleware('throttle:availability')
                ->name('trips.availability');
            Route::post('/fahrten/{trip}/buchen', [OrderController::class, 'store'])
                ->middleware('throttle:booking')
                ->name('trips.book');
            Route::patch('/fahrten/{trip}/positionen/{item}/email', [OrderController::class, 'updateEmail'])->name('trips.items.email');
            Route::post('/fahrten/{trip}/positionen/{item}/abgeben', [OrderController::class, 'giveBack'])->name('trips.items.give-back');
        });

        // Treasurer ("Kassenwart"): records incoming payments; admins only with the flag, never in support sessions.
        Route::prefix('kasse')
            ->middleware(['auth', 'fanclub.treasurer', 'two-factor'])
            ->name('treasury.')
            ->group(function () {
                Route::get('/', [TreasuryController::class, 'index'])->name('index');
                Route::get('/fahrten/{trip}', [TreasuryController::class, 'trip'])->whereNumber('trip')->name('trip');
                Route::post('/zahlungen/{payment}', [TreasuryController::class, 'markPaid'])->whereNumber('payment')->name('payments.paid');
                Route::delete('/zahlungen/{payment}', [TreasuryController::class, 'revert'])->whereNumber('payment')->name('payments.revert');
            });

        Route::prefix('admin')
            ->middleware(['auth', 'fanclub.admin', 'two-factor'])
            ->name('admin.')
            ->group(function () {
                Route::get('/', DashboardController::class)->name('dashboard');
                Route::get('/mitglieder', [MemberController::class, 'index'])->name('members.index');
                Route::patch('/mitglieder/{membership}', [MemberController::class, 'update'])->name('members.update');

                Route::get('/fahrten', [AdminTripController::class, 'index'])->name('trips.index');
                Route::get('/fahrten/neu', [AdminTripController::class, 'create'])->name('trips.create');
                Route::get('/fahrten/startzeiten', [AdminTripController::class, 'fullStartTimes'])->name('trips.start-times');
                Route::post('/fahrten', [AdminTripController::class, 'store'])->name('trips.store');
                Route::whereNumber('trip')->group(function () {
                    Route::get('/fahrten/{trip}/bearbeiten', [AdminTripController::class, 'edit'])->name('trips.edit');
                    Route::put('/fahrten/{trip}', [AdminTripController::class, 'update'])->name('trips.update');
                    Route::delete('/fahrten/{trip}', [AdminTripController::class, 'destroy'])->name('trips.destroy');
                    Route::post('/fahrten/{trip}/nichtmitglieder', [AdminTripController::class, 'openForNonMembers'])->name('trips.open-non-members');
                    Route::get('/fahrten/{trip}/bestellungen', [AdminOrderController::class, 'index'])->name('trips.orders');
                    Route::patch('/fahrten/{trip}/positionen/{item}', [AdminOrderController::class, 'updateItem'])->whereNumber('item')->name('trips.items.update');
                    Route::post('/fahrten/{trip}/bestellungen/aktion', [AdminOrderController::class, 'bulk'])->name('trips.orders.bulk');
                    Route::get('/fahrten/{trip}/export/{type}', [AdminOrderController::class, 'export'])->whereIn('type', ['verein', 'bus'])->name('trips.export');
                });

                Route::get('/mitgliederliste', [MemberListController::class, 'index'])->name('member-list.index');
                Route::post('/mitgliederliste', [MemberListController::class, 'store'])->name('member-list.store');
                Route::post('/mitgliederliste/import', [MemberListController::class, 'import'])->name('member-list.import');
                Route::post('/mitgliederliste/begruessung', [MemberListController::class, 'welcome'])->name('member-list.welcome');
                Route::delete('/mitgliederliste/{entry}', [MemberListController::class, 'destroy'])->whereNumber('entry')->name('member-list.destroy');

                Route::get('/einstellungen', [SettingsController::class, 'edit'])->name('settings.edit');
                Route::put('/einstellungen', [SettingsController::class, 'update'])->name('settings.update');
                Route::post('/einstellungen/logo', [LogoUploadController::class, 'storeForFanclub'])->name('settings.logo.store');
                Route::delete('/einstellungen/logo', [LogoUploadController::class, 'destroyForFanclub'])->name('settings.logo.destroy');
            });
    });
