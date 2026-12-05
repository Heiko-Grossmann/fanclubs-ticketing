<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use App\Models\User;
use App\Support\AccountRoles;
use App\Support\UserAgent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * "Über mich" (menu): e-mail, access and roles in every fanclub, two-factor status and signed-in devices.
 * Reachable as /konto and /{slug}/konto (same page, the latter keeps the fanclub's look).
 */
class AccountController extends Controller
{
    public function show(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $memberships = Membership::acrossFanclubs()
            ->with('fanclub')
            ->where('user_id', $user->getKey())
            ->get()
            ->sortBy(fn (Membership $m) => mb_strtolower($m->fanclub->name))
            ->map(fn (Membership $m) => [
                'fanclub' => $m->fanclub,
                'roles' => AccountRoles::membership($m),
                'reachable' => $m->fanclub->isActive(),
            ])
            ->values();

        $currentId = $request->session()->getId();
        $devices = DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->get(['id', 'user_agent', 'last_activity'])
            ->map(fn (object $s) => [
                'device' => UserAgent::describe($s->user_agent),
                'last_active' => Carbon::createFromTimestamp($s->last_activity, config('app.timezone')),
                'current' => $s->id === $currentId,
            ]);

        return view('account.show', [
            'user' => $user,
            'platformRoles' => AccountRoles::platform($user),
            'memberships' => $memberships,
            'devices' => $devices,
        ]);
    }

    /**
     * Signs out every other session and invalidates all "Gerät merken" cookies (new remember token);
     * this device stays signed in (and remembered, if it was).
     */
    public function logoutOtherDevices(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $remembered = $this->remembered($request);

        DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        $user->setRememberToken(Str::random(60));
        $user->save();
        Auth::guard('web')->login($user, $remembered);

        return back()->with('status', 'Du bist jetzt auf allen anderen Geräten abgemeldet.');
    }

    private function remembered(Request $request): bool
    {
        return $request->cookies->has(Auth::guard('web')->getRecallerName());
    }
}
