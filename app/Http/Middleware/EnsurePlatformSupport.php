<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform admins and support users (support area of the platform administration).
 */
class EnsurePlatformSupport
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->canProvideSupport(), 403, 'Kein Zugriff auf den Support-Bereich.');

        return $next($request);
    }
}
