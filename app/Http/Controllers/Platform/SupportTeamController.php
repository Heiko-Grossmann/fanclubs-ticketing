<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\SupportAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Platform admins grant and revoke the support role (platform admins themselves only via console).
 */
class SupportTeamController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
        ], [], ['email' => 'E-Mail-Adresse', 'first_name' => 'Vorname', 'last_name' => 'Nachname']);

        $email = User::normalizeEmail($data['email']);
        $user = User::firstOrCreate(['email' => $email], ['first_name' => $data['first_name'], 'last_name' => $data['last_name']]);

        if ($user->canProvideSupport()) {
            throw ValidationException::withMessages(['email' => 'Dieses Konto hat bereits Zugang zum Support-Bereich.']);
        }
        if ($user->hasAnyMembership()) {
            throw ValidationException::withMessages(['email' => 'Dieses Konto ist Mitglied eines Fanclubs. Für den Support bitte die Firmenadresse verwenden.']);
        }

        $user->forceFill(['is_platform_support' => true])->save();
        Audit::log('platform_support.granted', $user, ['email' => $email]);

        return back()->with('status', "{$user->full_name} ist jetzt im Support-Team. Anmeldung über die Plattformverwaltung, beim ersten Mal mit Einrichtung der Zwei-Faktor-Anmeldung.");
    }

    /**
     * Lost authenticator app of a platform admin or support user: set up again at the next login.
     * Not for the own account (would lock the acting admin out of the current check-in).
     */
    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->canProvideSupport(), 404);
        abort_if($user->is($request->user()), 403, 'Die eigene Zwei-Faktor-Anmeldung setzt ein anderer Plattform-Admin zurück.');

        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_timestep' => null])->save();
        Audit::log('two_factor.reset', $user, ['via' => 'platform', 'email' => $user->email]);

        return back()->with('status', "Zwei-Faktor-Anmeldung von {$user->full_name} zurückgesetzt. Sie wird bei der nächsten Anmeldung neu eingerichtet.");
    }

    public function destroy(User $user, SupportAccess $support): RedirectResponse
    {
        abort_unless($user->is_platform_support, 404);
        abort_if($user->is_platform_admin, 403, 'Plattform-Admins nur per Konsole ändern.');

        $support->endAllFor($user);
        $user->forceFill(['is_platform_support' => false])->save();
        Audit::log('platform_support.revoked', $user, ['email' => $user->email]);

        return back()->with('status', "{$user->full_name} ist nicht mehr im Support-Team. Offene Support-Sitzungen wurden beendet.");
    }
}
