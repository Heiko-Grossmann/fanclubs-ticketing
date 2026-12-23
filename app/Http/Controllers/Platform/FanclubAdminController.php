<?php

namespace App\Http\Controllers\Platform;

use App\Enums\FanclubStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Mail\FanclubAdminAddedMail;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;
use App\Support\Audit;
use App\Tenancy\CurrentFanclub;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Platform admin: add or remove fanclub admins, reset their two-factor login.
 */
class FanclubAdminController extends Controller
{
    public function __construct(private readonly CurrentFanclub $context) {}

    public function store(Request $request, Fanclub $fanclub): RedirectResponse
    {
        abort_if($fanclub->status === FanclubStatus::Requested, 404);

        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
        ], [], ['email' => 'E-Mail-Adresse', 'first_name' => 'Vorname', 'last_name' => 'Nachname']);

        $email = User::normalizeEmail($data['email']);
        $user = User::where('email', $email)->first();

        if ($user?->canProvideSupport()) {
            throw ValidationException::withMessages(['email' => 'Das ist ein Konto des Plattform-Teams. Als Fanclub-Admin bitte eine andere Adresse verwenden.']);
        }

        if ($user === null && (($data['first_name'] ?? '') === '' || ($data['last_name'] ?? '') === '')) {
            throw ValidationException::withMessages(['first_name' => 'Für ein neues Konto bitte Vor- und Nachname angeben.']);
        }

        $user = DB::transaction(function () use ($fanclub, $data, $email, $user): User {
            $user ??= User::create(['email' => $email, 'first_name' => trim($data['first_name']), 'last_name' => trim($data['last_name'])]);

            $this->context->runAs($fanclub, function () use ($user): void {
                $membership = Membership::query()->where('user_id', $user->id)->first();

                if ($membership?->isActiveAdmin()) {
                    throw ValidationException::withMessages(['email' => "{$user->full_name} ist bereits Admin."]);
                }

                $attributes = ['role' => MembershipRole::Admin, 'status' => MembershipStatus::Active, 'approved_at' => now(), 'approved_by' => auth()->id()];
                $membership ? $membership->update($attributes) : Membership::create(['user_id' => $user->id, ...$attributes]);
            });

            Audit::log('fanclub_admin.added', $user, ['email' => $user->email], $fanclub);

            return $user;
        });

        Mail::mailer(FanclubAdminAddedMail::unrequestedMailer())->to($user->email)->queue(new FanclubAdminAddedMail(
            fanclubName: $fanclub->name,
            adminUrl: route('fanclub.admin.dashboard', ['fanclub' => $fanclub->slug]),
        ));

        return back()->with('status', "{$user->full_name} ist jetzt Admin von „{$fanclub->name}“.");
    }

    /**
     * Admin becomes a regular member again; the last admin cannot be removed.
     */
    public function destroy(Fanclub $fanclub, User $user): RedirectResponse
    {
        $this->context->runAs($fanclub, function () use ($fanclub, $user): void {
            DB::transaction(function () use ($fanclub, $user): void {
                $admins = Membership::query()
                    ->where('role', MembershipRole::Admin)->where('status', MembershipStatus::Active)
                    ->lockForUpdate()->get();

                $membership = $admins->firstWhere('user_id', $user->id) ?? abort(404);

                if ($admins->count() <= 1) {
                    throw ValidationException::withMessages(['admins' => 'Der letzte Admin kann nicht entfernt werden. Trage zuerst einen weiteren Admin ein.']);
                }

                $membership->update(['role' => MembershipRole::Member]);
                Audit::log('fanclub_admin.removed', $user, ['email' => $user->email], $fanclub);
            });
        });

        return back()->with('status', "{$user->full_name} ist kein Admin mehr (bleibt Mitglied).");
    }

    /**
     * Lost authenticator app: the admin sets up two-factor login again at the next login.
     */
    public function resetTwoFactor(Fanclub $fanclub, User $user): RedirectResponse
    {
        $isAdmin = $this->context->runAs($fanclub, fn () => Membership::query()
            ->where('user_id', $user->id)->where('role', MembershipRole::Admin)->exists());
        abort_unless($isAdmin, 404);
        abort_if($user->is(auth()->user()), 403, 'Die eigene Zwei-Faktor-Anmeldung setzt ein anderer Plattform-Admin zurück.');

        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_timestep' => null])->save();
        Audit::log('two_factor.reset', $user, ['via' => 'platform'], $fanclub);

        return back()->with('status', "Zwei-Faktor-Anmeldung von {$user->full_name} zurückgesetzt. Sie wird bei der nächsten Anmeldung neu eingerichtet.");
    }
}
