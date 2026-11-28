<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireTwoFactor;
use App\Models\User;
use App\Support\Audit;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'code' => 'Zu viele Versuche. Bitte warte '.RateLimiter::availableIn($key).' Sekunden.',
            ]);
        }

        $timestep = strlen($code) === 6
            ? $this->google2fa->verifyKeyNewer($secret, $code, $lastTimestep ?? 0, 1)
            : false;

        if ($timestep === false || $timestep === true) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['code' => 'Der Code ist ungültig. Prüfe die Uhrzeit deines Smartphones.']);
        }

        RateLimiter::clear($key);

        return (int) $timestep;
    }
}
