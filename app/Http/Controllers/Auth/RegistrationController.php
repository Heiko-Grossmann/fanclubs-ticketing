<?php

namespace App\Http\Controllers\Auth;

use App\Actions\RequestMembership;
use App\Exceptions\MemberLimitReached;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Tenancy\CurrentFanclub;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Second half of the code login for unknown addresses: the email is already
 * verified by the code, now we ask for the name and create a pending membership.
 */
class RegistrationController extends Controller
{
    public const SESSION_KEY = 'registration';

    /** Verified email stays usable for registration this long. */
    private const VALID_SECONDS = 1800;

    public function __construct(private readonly CurrentFanclub $current) {}

    public function create(Request $request): View|RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->route('fanclub.home');
        }

        $pending = $this->pendingRegistration($request);

        if ($pending === null) {
            return redirect()->route('fanclub.login')
                ->with('status', 'Bitte bestätige zuerst deine E-Mail-Adresse mit einem Code.');
        }

        return view('auth.register', ['email' => $pending['email']]);
    }

    public function store(Request $request, RequestMembership $requestMembership): RedirectResponse
    {
        $pending = $this->pendingRegistration($request);

        if ($pending === null) {
            return redirect()->route('fanclub.login')
                ->with('status', 'Die Bestätigung ist abgelaufen. Bitte fordere einen neuen Code an.');
        }

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
        ], [], ['first_name' => 'Vorname', 'last_name' => 'Nachname']);

        try {
            $user = DB::transaction(function () use ($pending, $data, $requestMembership): User {
                $user = User::firstOrCreate(
                    ['email' => $pending['email']],
                    ['first_name' => trim($data['first_name']), 'last_name' => trim($data['last_name']), 'email_verified_at' => now()],
                );

                $requestMembership->handle($user);

                return $user;
            });
        } catch (MemberLimitReached $e) {
            $request->session()->forget(self::SESSION_KEY);
            $fanclub = app(CurrentFanclub::class)->require();

            return redirect()->route('fanclub.login')->withErrors(['email' => $e->userMessage($fanclub->name)]);
        }

        $request->session()->forget(self::SESSION_KEY);
        LoginController::login($user, (bool) $pending['remember']);

        return redirect()->route('fanclub.home');
    }

    /**
     * @return array{email: string, fanclub_id: int, verified_at: int, remember: bool}|null
     */
    private function pendingRegistration(Request $request): ?array
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (! is_array($pending)
            || ($pending['fanclub_id'] ?? null) !== $this->current->id()
            || ($pending['verified_at'] ?? 0) < now()->getTimestamp() - self::VALID_SECONDS) {
            return null;
        }

        return $pending;
    }
}
