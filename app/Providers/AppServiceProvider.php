<?php

namespace App\Providers;

use App\Mail\Transport\FallbackTransport;
use App\Support\SupportAccess;
use App\Tenancy\CurrentFanclub;
use Illuminate\Auth\AuthManager;
use Illuminate\Auth\SessionGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** "Gerät merken": remember-me cookie lifetime. */
    public const REMEMBER_MINUTES = 60 * 24 * 30;

    public function register(): void
    {
        $this->app->scoped(CurrentFanclub::class);
        $this->app->scoped(SupportAccess::class);
    }

    public function boot(): void
    {
        Auth::resolved(function (AuthManager $auth): void {
            $guard = $auth->guard('web');

            if ($guard instanceof SessionGuard) {
                $guard->setRememberDuration(self::REMEMBER_MINUTES);
            }
        });

        // Mail provider first, the server's own Postfix if it fails (config mail.mailers.fallback).
        Mail::extend('fallback', fn (array $config) => new FallbackTransport(
            $this->app->make('mail.manager'),
            $this->app->make('cache')->store(),
            array_values($config['mailers'] ?? []),
            (int) ($config['retry_after'] ?? 120),
        ));

        // German weekday/month names in Carbon's isoFormat()/translatedFormat().
        Date::setLocale(config('app.locale'));

        RateLimiter::for('fanclub-request', fn (Request $request) => Limit::perHour(5)->by($request->ip()));

        // Booking submissions per member (protects the booking lock at booking start).
        RateLimiter::for('booking', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
        // Free-seat polling of the booking form (every 15 s per open form, several tabs allowed).
        RateLimiter::for('availability', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
        // Support form (menu → Support): mail to the platform team per account.
        RateLimiter::for('support-request', fn (Request $request) => Limit::perHour(5)->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
    }
}
