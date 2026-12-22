<?php

namespace App\Http\Controllers\Auth;

use App\Actions\RequestMembership;
use App\Exceptions\MemberLimitReached;
use App\Http\Controllers\Controller;
use App\Mail\LoginCodeMail;
use App\Models\Fanclub;
use App\Models\MemberListEntry;
use App\Models\User;
use App\Services\LoginCodeService;
use App\Support\MemberLimit;
use App\Support\SupportAccess;
use App\Tenancy\CurrentFanclub;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Login with email + one-time code. Used for both contexts:
 * - fanclub:  /{fanclub}/anmelden  (unknown addresses continue to registration)
 * - platform: /plattform/anmelden  (platform admins and support users only)
 */
class LoginController extends Controller
{
    private const SESSION_KEY = 'login';

    public function __construct(
        private readonly CurrentFanclub $current,
        private readonly LoginCodeService $codes,
        private readonly RequestMembership $requestMembership,
        private readonly SupportAccess $support,
    ) {}

    public function showEmailForm(Request $request): View|RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect($this->homeUrl());
        }

        return view('auth.email', ['routePrefix' => $this->routePrefix()]);
    }

    public function sendCode(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['email' => ['required', 'string', 'email', 'max:255']],
            [],
            ['email' => 'E-Mail-Adresse'],
        );
        $email = User::normalizeEmail($data['email']);
        $fanclub = $this->current->get();
        $limits = config('platform.login_codes');

        // Known: an account or an address on this fanclub's member list (no account before the first login).
        $isKnown = User::where('email', $email)->exists()
            || ($fanclub !== null && MemberListEntry::query()->where('email', $email)->exists());
        $emailKey = hash('sha256', $email);

        $this->throttle(
            field: 'email',
            limits: [
                "login-code:email:{$emailKey}" => [$limits['per_email_10_minutes'], 600],
                "login-code:email-day:{$emailKey}" => [$limits['per_email_day'], 86400],
                // Same visible limit for known and unknown addresses, so it reveals nothing about the address.
                'login-code:ip:'.$request->ip() => [$limits['per_ip_hour'], 3600],
            ],
        );

        // Platform: only platform staff get a code, but the response looks the same (no enumeration).
        $sendCode = $fanclub !== null
            || User::where('email', $email)
                ->where(fn ($q) => $q->where('is_platform_admin', true)->orWhere('is_platform_support', true))
                ->exists();

        // Codes to unknown addresses (registrations) are capped per fanclub and in total so that nobody can use up
        // the mail quota or the sender reputation. When the cap is reached the response looks the same (no enumeration).
        if ($sendCode && ! $isKnown && ! $this->allowNewAddressCode($fanclub, (string) $request->ip())) {
            $sendCode = false;
        }

        $delivered = ! $sendCode || $this->deliverCode($email);

        $request->session()->put(self::SESSION_KEY, ['email' => $email, 'context' => $this->contextKey()]);
        $response = redirect()->route($this->routePrefix().'login.code');

        // Platform: no notice, it would reveal that the address belongs to platform staff.
        return $delivered || $fanclub === null ? $response : $response->with('code_not_sent', true);
    }

    /**
     * Sends a new code within the request (the user is waiting for it); false if the mail provider fails or stalls.
     * The code stays valid then: after a timeout the provider may still deliver the mail.
     */
    private function deliverCode(string $email): bool
    {
        $code = $this->codes->issue($email);

        // Only for this request; queued mails keep the default timeout.
        $timeout = config('platform.login_codes.mail_timeout');
        config(['mail.mailers.smtp.timeout' => $timeout, 'mail.mailers.ses.timeout' => $timeout]);

        try {
            Mail::to($email)->send(new LoginCodeMail($code, $this->contextName(), LoginCodeService::TTL_MINUTES));
        } catch (TransportExceptionInterface $e) {
            // Class only: the message and debug output may contain the address or credentials.
            Log::error('Login code mail could not be sent', ['exception' => $e::class, 'code' => $e->getCode(), 'context' => $this->contextKey()]);

            return false;
        }

        return true;
    }

    public function showCodeForm(Request $request): View|RedirectResponse
    {
        $pending = $this->pendingLogin($request);

        if ($pending === null) {
            return redirect()->route($this->routePrefix().'login');
        }

        return view('auth.code', [
            'routePrefix' => $this->routePrefix(),
            'email' => $pending['email'],
        ]);
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $pending = $this->pendingLogin($request);

        if ($pending === null) {
            return redirect()->route($this->routePrefix().'login');
        }

        $request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => 'Code']);
        $code = preg_replace('/\D/', '', (string) $request->input('code'));

        $this->throttle(field: 'code', limits: ['login-verify:ip:'.$request->ip() => [30, 600]]);

        if (strlen($code) !== 6 || ! $this->codes->verify($pending['email'], $code)) {
            throw ValidationException::withMessages([
                'code' => 'Der Code ist falsch oder abgelaufen. Nach '.LoginCodeService::MAX_ATTEMPTS.' Fehlversuchen brauchst du einen neuen Code.',
            ]);
        }

        $remember = $request->boolean('remember');
        $request->session()->forget(self::SESSION_KEY);
        $request->session()->regenerate();

        $user = User::where('email', $pending['email'])->first();
        $fanclub = $this->current->get();

        if ($fanclub === null) {
            if ($user === null || ! $user->canProvideSupport()) {
                return redirect()->route('platform.login')->withErrors([
                    'email' => 'Für diese E-Mail-Adresse besteht kein Zugang zur Plattformverwaltung.',
                ]);
            }

            $this->login($user, $remember);

            return redirect()->intended(self::platformHome($user));
        }

        // Address on the fanclub's member list: account and membership without approval.
        $listedEntry = MemberListEntry::query()->where('email', $pending['email'])->first();

        if ($user === null && $listedEntry !== null) {
            try {
                $user = DB::transaction(function () use ($pending, $listedEntry): User {
                    $user = User::create([
                        'first_name' => $listedEntry->first_name,
                        'last_name' => $listedEntry->last_name,
                        'email' => $pending['email'],
                        'email_verified_at' => now(),
                    ]);
                    $this->requestMembership->handle($user);

                    return $user;
                });
            } catch (MemberLimitReached $e) {
                return redirect()->route('fanclub.login')->withErrors(['email' => $e->userMessage($fanclub->name)]);
            }
            $this->login($user, $remember);

            return redirect()->route('fanclub.home')
                ->with('status', "Willkommen bei {$fanclub->name}! Du bist als Mitglied freigeschaltet.");
        }

        if ($user === null) {
            if (MemberLimit::isFull($fanclub)) {
                return redirect()->route('fanclub.login')->withErrors(['email' => (new MemberLimitReached)->userMessage($fanclub->name)]);
            }
            $request->session()->put(RegistrationController::SESSION_KEY, [
                'email' => $pending['email'],
                'fanclub_id' => $fanclub->getKey(),
                'verified_at' => now()->getTimestamp(),
                'remember' => $remember,
            ]);

            return redirect()->route('fanclub.register');
        }

        $this->login($user, $remember);

        if ($listedEntry !== null) {
            // e.g. pending registration or account of another fanclub, listed meanwhile
            try {
                $this->requestMembership->handle($user);
            } catch (MemberLimitReached $e) {
                return redirect()->route('fanclub.home')->with('status', $e->userMessage($fanclub->name));
            }
        }

        return redirect()->intended(route('fanclub.home'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->support->endFromSession($request->session());
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($this->current->get() !== null ? route('fanclub.home') : route('home'));
    }

    public static function login(User $user, bool $remember): void
    {
        Auth::guard('web')->login($user, $remember);

        $user->forceFill([
            'last_login_at' => now(),
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();
    }

    /**
     * @param  array<string, array{0: int, 1: int}>  $limits  key => [max attempts, decay seconds]
     */
    /**
     * Counts a code for an unknown address against the hourly caps (per IP, per fanclub, total);
     * false (and one warning per hour and cap) when a cap is reached.
     */
    private function allowNewAddressCode(?Fanclub $fanclub, string $ip): bool
    {
        $limits = config('platform.login_codes');
        $caps = [
            "login-code:new:ip:{$ip}" => $limits['new_addresses_hour_per_ip'],
            'login-code:new:all' => $limits['new_addresses_hour_total'],
        ];
        if ($fanclub !== null) {
            $caps["login-code:new:fanclub:{$fanclub->id}"] = $limits['new_addresses_hour_per_fanclub'];
        }

        foreach ($caps as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                if (Cache::add("{$key}:warned", true, 3600)) {
                    Log::warning('Login codes for new addresses capped', ['limit' => $key, 'max_per_hour' => $max, 'fanclub' => $fanclub?->slug]);
                }

                return false;
            }
        }

        foreach (array_keys($caps) as $key) {
            RateLimiter::hit($key, 3600);
        }

        return true;
    }

    private function throttle(string $field, array $limits): void
    {
        foreach ($limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

                throw ValidationException::withMessages([
                    $field => "Zu viele Versuche. Bitte warte {$minutes} Minute(n) und versuche es dann erneut.",
                ]);
            }
        }

        foreach ($limits as $key => [, $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }

    /**
     * @return array{email: string, context: string}|null
     */
    private function pendingLogin(Request $request): ?array
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        return is_array($pending) && ($pending['context'] ?? null) === $this->contextKey() ? $pending : null;
    }

    private function routePrefix(): string
    {
        return $this->current->get() !== null ? 'fanclub.' : 'platform.';
    }

    private function contextKey(): string
    {
        $id = $this->current->id();

        return $id !== null ? 'fanclub:'.$id : 'platform';
    }

    private function contextName(): string
    {
        return $this->current->get()?->name ?? config('app.name').' (Plattformverwaltung)';
    }

    private function homeUrl(): string
    {
        return $this->current->get() !== null ? route('fanclub.home') : self::platformHome(auth()->user());
    }

    /** Start page of the platform administration: support users only have the support area. */
    public static function platformHome(?User $user): string
    {
        return $user?->is_platform_admin ? route('platform.index') : route('platform.support.index');
    }
}
