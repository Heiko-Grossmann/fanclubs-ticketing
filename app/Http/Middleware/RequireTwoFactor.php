<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin areas require TOTP: set up once, then confirmed once per session.
 * ("Gerät merken" keeps the login, but not the second factor.)
 */
class RequireTwoFactor
{
    public const SESSION_KEY = 'two_factor_passed';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->guest(route('two-factor.setup'));
        }

        if ($request->session()->get(self::SESSION_KEY) !== $user->getKey()) {
            return redirect()->guest(route('two-factor.challenge'));
        }

        return $next($request);
    }
}
