<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires an active membership (member or admin) in the current fanclub.
 * Others are sent to the fanclub start page, which explains their state.
 */
class EnsureFanclubMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $membership = $request->user()?->memberships()->first();

        if (! $membership?->isActive()) {
            return redirect()->route('fanclub.home');
        }

        $request->attributes->set('membership', $membership);

        return $next($request);
    }
}
