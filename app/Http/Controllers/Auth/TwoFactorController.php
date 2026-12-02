<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireTwoFactor;
use App\Mail\TwoFactorFailuresMail;
use App\Models\User;
use App\Support\Audit;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP (authenticator app) for admins: setup and per-session challenge.
 */
class TwoFactorController extends Controller
{
    private const SETUP_SECRET_KEY = 'two_factor_setup_secret';

    /** Wrong codes per user: per minute against typos, per hour against guessing (at most 480 a day). */
    public const MAX_PER_MINUTE = 5;

    public const MAX_PER_HOUR = 20;

    /** Wrong codes within an hour after which the user is warned by mail. */
    public const NOTIFY_AFTER_FAILURES = 10;

    public function __construct(private readonly Google2FA $google2fa) {}

    public function setup(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.challenge');
        }

        $secret = $request->session()->get(self::SETUP_SECRET_KEY);
        if (! is_string($secret)) {
            $secret = $this->google2fa->generateSecretKey(32);
            $request->session()->put(self::SETUP_SECRET_KEY, $secret);
        }

        $otpauthUrl = $this->google2fa->getQRCodeUrl(self::issuer(), $user->email, $secret);
        $qrSvg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($otpauthUrl);

        return view('auth.two-factor-setup', [
            'qrSvg' => $qrSvg,
            'secret' => trim(chunk_split($secret, 4, ' ')),
        ]);
    }

    /**
     * Name shown in the authenticator app. Outside production the environment is added,
     * so staging and production entries can be told apart ("Fanclubs-Ticketing (staging)").
     */
    public static function issuer(): string
    {
        $name = (string) config('app.name');

        return app()->isProduction() ? $name : $name.' ('.app()->environment().')';
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();
        $secret = $request->session()->get(self::SETUP_SECRET_KEY);

        if ($user->hasTwoFactorEnabled() || ! is_string($secret)) {
            return redirect()->route('two-factor.setup');
        }

        $timestep = $this->verify($request, $user, $secret, null);

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_last_timestep' => $timestep,
        ])->save();

        $request->session()->forget(self::SETUP_SECRET_KEY);
        $request->session()->put(RequireTwoFactor::SESSION_KEY, $user->getKey());
        Audit::log('two_factor.enabled', $user);

        return redirect()->intended(route('home'))
            ->with('status', 'Zwei-Faktor-Anmeldung ist eingerichtet.');
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        if (! $request->user()->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.setup');
        }

        return view('auth.two-factor-challenge');
    }

    public function verifyChallenge(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.setup');
        }

        $timestep = $this->verify($request, $user, $user->two_factor_secret, $user->two_factor_last_timestep);

        $user->forceFill(['two_factor_last_timestep' => $timestep])->save();
        $request->session()->regenerate();
        $request->session()->put(RequireTwoFactor::SESSION_KEY, $user->getKey());

        return redirect()->intended(route('home'));
    }

    /**
     * Returns the accepted timestep; rejects replays of an already used code.
     */
    private function verify(Request $request, User $user, string $secret, ?int $lastTimestep): int
    {
        $request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => 'Code']);
        $code = preg_replace('/\D/', '', (string) $request->input('code'));

        $key = 'two-factor:'.$user->getKey();
        $hourKey = 'two-factor:hour:'.$user->getKey();
        foreach ([[$key, self::MAX_PER_MINUTE], [$hourKey, self::MAX_PER_HOUR]] as [$limitKey, $max]) {
            if (RateLimiter::tooManyAttempts($limitKey, $max)) {
                $wait = RateLimiter::availableIn($limitKey);

                throw ValidationException::withMessages([
                    'code' => $wait > 60
                        ? 'Zu viele Versuche. Bitte warte '.(int) ceil($wait / 60).' Minuten.'
                        : "Zu viele Versuche. Bitte warte {$wait} Sekunden.",
                ]);
            }
        }

        $timestep = strlen($code) === 6
            ? $this->google2fa->verifyKeyNewer($secret, $code, $lastTimestep ?? 0, 1)
            : false;

        if ($timestep === false || $timestep === true) {
            RateLimiter::hit($key, 60);
            $failures = RateLimiter::hit($hourKey, 3600);
            $this->warnAboutFailures($user, $failures);

            throw ValidationException::withMessages(['code' => 'Der Code ist ungültig. Prüfe die Uhrzeit deines Smartphones.']);
        }

        RateLimiter::clear($key);
        RateLimiter::clear($hourKey);

        return (int) $timestep;
    }

    /**
     * Whoever reaches the TOTP step already used a login code from the user's mailbox, so repeated
     * wrong codes are a strong sign of a compromised mailbox: tell the user (at most once per hour).
     */
    private function warnAboutFailures(User $user, int $failures): void
    {
        if ($failures < self::NOTIFY_AFTER_FAILURES || ! Cache::add('two-factor:notified:'.$user->getKey(), true, 3600)) {
            return;
        }

        Log::warning('Repeated wrong TOTP codes', ['user_id' => $user->getKey(), 'failures' => $failures]);

        Mail::to($user->email)->queue(new TwoFactorFailuresMail(
            name: $user->first_name,
            failures: $failures,
            at: now()->isoFormat('DD.MM.YYYY, HH:mm'),
        ));
    }
}
