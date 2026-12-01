<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Bootstraps the first platform admin on a server (no public sign-up for this role).
 */
class MakePlatformAdmin extends Command
{
    protected $signature = 'app:platform-admin {email} {--first-name=} {--last-name=}';

    protected $description = 'Legt einen Plattform-Admin an oder ernennt ein bestehendes Konto dazu';

    public function handle(): int
    {
        $email = User::normalizeEmail((string) $this->argument('email'));

        if (Validator::make(['email' => $email], ['email' => 'required|email'])->fails()) {
            $this->error('Ungültige E-Mail-Adresse.');

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();

        if ($user === null) {
            $first = $this->option('first-name') ?: $this->ask('Vorname');
            $last = $this->option('last-name') ?: $this->ask('Nachname');

            $user = User::create(['email' => $email, 'first_name' => $first, 'last_name' => $last]);
        }

        if ($user->hasAnyMembership()) {
            $this->error('Dieses Konto ist Mitglied eines Fanclubs. Plattform-Admins nutzen eine eigene (Firmen-)Adresse.');

            return self::FAILURE;
        }

        $user->forceFill(['is_platform_admin' => true])->save();
        Audit::log('platform_admin.granted', $user, ['via' => 'console']);

        $this->info("{$user->email} ist Plattform-Admin. Anmeldung: ".route('platform.login'));

        return self::SUCCESS;
    }
}
