<?php

namespace App\Http\Middleware;

use App\Support\SupportAccess;
use App\Tenancy\CurrentFanclub;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires an active admin membership in the current fanclub.
 * Platform staff (never members) need an active support session for this fanclub instead.
 */
class EnsureFanclubAdmin
{
    public function __construct(
        private readonly CurrentFanclub $current,
        private readonly SupportAccess $support,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->canProvideSupport()) {
            $session = $this->support->resolve($user, $this->current->get(), $request->session());

            if ($session === null) {
                return redirect()->route('platform.support.index')
                    ->with('status', 'Für diesen Fanclub ist keine Support-Sitzung aktiv (abgelaufen oder beendet). Starte bei Bedarf eine neue.');
            }

            $this->support->setCurrent($session);
            View::share('supportSession', $session);

            return $next($request);
        }

        $membership = $user?->memberships()->first();

        abort_unless($membership?->isActiveAdmin(), 403, 'Kein Zugriff auf den Admin-Bereich dieses Fanclubs.');

        $request->attributes->set('membership', $membership);

        return $next($request);
    }
}
