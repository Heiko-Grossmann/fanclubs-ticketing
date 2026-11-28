<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires an active admin membership in the current fanclub.
 */
class EnsureFanclubAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $membership = $request->user()?->memberships()->first();

        abort_unless($membership?->isActiveAdmin(), 403, 'Kein Zugriff auf den Admin-Bereich dieses Fanclubs.');

        $request->attributes->set('membership', $membership);

        return $next($request);
    }
}
