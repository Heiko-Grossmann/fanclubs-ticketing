<?php

namespace App\Http\Middleware;

use App\Support\SupportAccess;
use App\Tenancy\CurrentFanclub;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires an active membership (member or admin) in the current fanclub.
 * Others are sent to the fanclub start page, which explains their state.
 *
 * Platform staff with an active support session see the member area read-only
 * (preview, no booking, giving back or editing).
 */
class EnsureFanclubMember
{
    public function __construct(
        private readonly CurrentFanclub $current,
        private readonly SupportAccess $support,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->canProvideSupport()) {
            $fanclub = $this->current->get();
            $session = $this->support->resolve($user, $fanclub, $request->session());

            if ($session === null) {
                return redirect()->route('fanclub.home');
            }

            abort_unless($request->isMethodSafe(), 403, 'Vorschau im Support: Buchen und Ändern sind nicht möglich.');

            $this->support->setCurrent($session);
            View::share('supportSession', $session);
            View::share('supportPreview', true);
            $request->attributes->set('membership', SupportAccess::previewMembership($user, $fanclub));
            $request->attributes->set('support_preview', true);

            return $next($request);
        }

        $membership = $user?->memberships()->first();

        if (! $membership?->isActive()) {
            return redirect()->route('fanclub.home');
        }

        $request->attributes->set('membership', $membership);

        return $next($request);
    }
}
