<?php

namespace App\Http\Controllers;

use App\Actions\RequestMembership;
use App\Exceptions\MemberLimitReached;
use App\Models\Order;
use App\Models\Trip;
use App\Support\SupportAccess;
use App\Tenancy\CurrentFanclub;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\View\View;

class FanclubHomeController extends Controller
{
    /**
     * Start page of a fanclub. Shows login, waiting state or the member area.
     */
    public function show(Request $request, CurrentFanclub $current, SupportAccess $support): View
    {
        $user = $request->user();
        $membership = $user?->memberships()->first();

        // Platform staff: member view as read-only preview during a support session.
        if ($user?->canProvideSupport()) {
            $session = $support->resolve($user, $current->get(), $request->session());
            $membership = null;

            if ($session !== null) {
                $support->setCurrent($session);
                ViewFacade::share('supportSession', $session);
                ViewFacade::share('supportPreview', true);
                $membership = SupportAccess::previewMembership($user, $current->get());
            }
        }

        $trips = $membership?->isActive()
            ? Trip::query()->visibleToMembers()->with('categories')->orderBy('match_date')->orderBy('kickoff_time')->get()
            : collect();

        $orderedTripIds = $trips->isEmpty()
            ? []
            : Order::query()->where('user_id', $user->id)->whereIn('trip_id', $trips->pluck('id'))->pluck('trip_id')->all();

        return view('fanclub.home', [
            'user' => $user,
            'membership' => $membership,
            'trips' => $trips,
            'orderedTripIds' => $orderedTripIds,
        ]);
    }

    /**
     * Logged-in user (e.g. member of another fanclub) asks for access to this fanclub.
     */
    public function requestMembership(Request $request, RequestMembership $requestMembership): RedirectResponse
    {
        // Platform staff accounts are never fanclub members (private address for that).
        if ($request->user()->canProvideSupport()) {
            return redirect()->route('fanclub.home');
        }

        try {
            $requestMembership->handle($request->user());
        } catch (MemberLimitReached $e) {
            return redirect()->route('fanclub.home')->with('status', $e->userMessage(app(CurrentFanclub::class)->require()->name));
        }

        return redirect()->route('fanclub.home')
            ->with('status', 'Deine Anfrage ist eingegangen. Ein Admin des Fanclubs gibt dich frei.');
    }
}
