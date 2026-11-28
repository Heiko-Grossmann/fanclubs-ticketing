<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Command;

/**
 * For admins who lost their authenticator app. They set it up again at the next login.
 */
class ResetTwoFactor extends Command
{
    protected $signature = 'app:reset-two-factor {email}';

    protected $description = 'Setzt die Zwei-Faktor-Anmeldung eines Kontos zurück';

    public function handle(): int
    {
        $user = User::where('email', User::normalizeEmail((string) $this->argument('email')))->first();

        if ($user === null) {
            $this->error('Kein Konto mit dieser E-Mail-Adresse.');

            return self::FAILURE;
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_timestep' => null,
        ])->save();

        Audit::log('two_factor.reset', $user, ['via' => 'console']);
        $this->info("Zwei-Faktor-Anmeldung für {$user->email} zurückgesetzt.");

        return self::SUCCESS;
    }
}
