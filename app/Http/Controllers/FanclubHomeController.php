<?php

namespace App\Http\Controllers;

use App\Actions\RequestMembership;
use App\Models\Order;
use App\Models\Trip;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FanclubHomeController extends Controller
{
    /**
     * Start page of a fanclub. Shows login, waiting state or the member area.
     */
    public function show(Request $request): View
    {
        $user = $request->user();
        $membership = $user?->memberships()->first();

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
        // Platform admins test with separate fanclub accounts; no pending memberships for them.
        if ($request->user()->is_platform_admin && $request->user()->memberships()->doesntExist()) {
            return redirect()->route('fanclub.home');
        }

        $requestMembership->handle($request->user());

        return redirect()->route('fanclub.home')
            ->with('status', 'Deine Anfrage ist eingegangen. Ein Admin des Fanclubs gibt dich frei.');
    }
}
