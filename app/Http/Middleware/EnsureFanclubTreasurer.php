<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires an active treasurer ("Kassenwart") membership in the current fanclub.
 * Platform staff never get here, not even in a support session: recording money is the fanclub's job.
 */
class EnsureFanclubTreasurer
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if($user?->canProvideSupport(), 403, 'Zahlungseingänge vermerkt nur der Fanclub selbst.');

        $membership = $user?->memberships()->first();

        abort_unless($membership?->isActiveTreasurer(), 403, 'Nur Kassenwarte haben Zugriff auf die Kasse.');

        $request->attributes->set('membership', $membership);

        return $next($request);
    }
}
