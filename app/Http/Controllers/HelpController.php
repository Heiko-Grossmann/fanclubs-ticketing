<?php

namespace App\Http\Controllers;

use App\Enums\MembershipStatus;
use App\Models\User;
use App\Support\AccountRoles;
use App\Tenancy\CurrentFanclub;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Help page (/hilfe, /{slug}/hilfe), public. Sections for login, members, non-members, treasurers and
 * fanclub admins; the sections matching the visitor's roles are opened.
 */
class HelpController extends Controller
{
    public const SECTIONS = [
        'login' => 'Anmelden',
        'member' => 'Für Mitglieder',
        'non-member' => 'Für Nichtmitglieder',
        'treasurer' => 'Für Kassenwarte',
        'admin' => 'Für Fanclub-Admins',
    ];

    public function __invoke(Request $request, CurrentFanclub $current): View
    {
        return view('help.show', ['open' => $this->openSections($request->user(), $current)]);
    }

    /** @return list<string> */
    private function openSections(?User $user, CurrentFanclub $current): array
    {
        if ($user === null) {
            return ['login'];
        }
        if ($user->canProvideSupport()) {
            return ['admin'];
        }

        $membership = AccountRoles::membershipIn($user, $current->get());
        if ($membership === null || $membership->status !== MembershipStatus::Active) {
            return ['login', 'member'];
        }

        return array_values(array_filter([
            $membership->is_club_member ? 'member' : 'non-member',
            $membership->is_treasurer ? 'treasurer' : null,
            $membership->isActiveAdmin() ? 'admin' : null,
        ]));
    }
}
