<?php

namespace App\Http\Controllers;

use App\Actions\RequestMembership;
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

        return view('fanclub.home', [
            'user' => $user,
            'membership' => $membership,
            'trips' => $trips,
        ]);
    }

    /**
     * Logged-in user (e.g. member of another fanclub) asks for access to this fanclub.
     */
    public function requestMembership(Request $request, RequestMembership $requestMembership): RedirectResponse
    {
        $requestMembership->handle($request->user());

        return redirect()->route('fanclub.home')
            ->with('status', 'Deine Anfrage ist eingegangen. Ein Admin des Fanclubs gibt dich frei.');
    }
}
