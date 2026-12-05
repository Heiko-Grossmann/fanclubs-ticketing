<?php

namespace App\Console\Commands;

use App\Actions\SaveTrip;
use App\Enums\FanclubPlan;
use App\Enums\FanclubStatus;
use App\Http\Middleware\RequireTwoFactor;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\Trip;
use App\Models\User;
use App\Support\LoadTest;
use App\Tenancy\CurrentFanclub;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PragmaRX\Google2FA\Google2FA;

/**
 * Creates load test fanclubs with members, one published trip each and
 * logged-in sessions, and writes the session cookies to a CSV for k6
 * (loadtest/README.md, docs/performance.md). Never in production.
 */
class LoadTestSeed extends Command
{
    protected $signature = 'app:loadtest-seed
        {--fanclubs=2 : Anzahl Lasttest-Fanclubs}
        {--members=1000 : Mitglieder insgesamt, gleichmäßig auf die Fanclubs verteilt}
        {--quota=300 : Tickets je Fahrt (60 % Stehplatz, 40 % Sitzplatz)}
        {--start-in=10 : Minuten bis zum Buchungsstart (0 = sofort offen)}
        {--no-waitlist : Festes Kontingent ohne Warteliste}
        {--sessions-only : Nur neue Sitzungen und CSV für vorhandene Lasttest-Fanclubs}
        {--output= : Pfad der CSV (Standard storage/app/private/loadtest/sessions.csv)}';

    protected $description = 'Testdaten und Sitzungen für Lasttests anlegen (nie in Produktion)';

    public function handle(SaveTrip $saveTrip): int
    {
        if ($reason = LoadTest::refuse()) {
            $this->error($reason);

            return self::FAILURE;
        }

        $existing = LoadTest::fanclubs();

        if ($this->option('sessions-only')) {
            if ($existing->isEmpty()) {
                $this->error('Keine Lasttest-Fanclubs vorhanden. Erst ohne --sessions-only anlegen.');

                return self::FAILURE;
            }

            return $this->writeSessions($existing);
        }

        if ($existing->isNotEmpty()) {
            $this->error('Es gibt schon Lasttest-Fanclubs. Erst app:loadtest-cleanup ausführen oder --sessions-only verwenden.');

            return self::FAILURE;
        }

        $count = max(1, (int) $this->option('fanclubs'));
        $members = max(1, (int) $this->option('members'));
        $quota = max(2, (int) $this->option('quota'));

        for ($i = 1; $i <= $count; $i++) {
            $perFanclub = intdiv($members, $count) + ($i <= $members % $count ? 1 : 0);
            $fanclub = $this->createFanclub($i);
            $this->createMembers($fanclub, $i, $perFanclub);
            $trip = $this->createTrip($fanclub, $saveTrip, $quota);
            $this->info("/{$fanclub->slug}: {$perFanclub} Mitglieder, 1 Admin, Fahrt {$trip->id}, START_AT={$trip->booking_from->toIso8601String()}");
        }

        return $this->writeSessions(LoadTest::fanclubs());
    }

    private function createFanclub(int $i): Fanclub
    {
        return Fanclub::create([
            'name' => "Lasttest {$i}",
            'slug' => LoadTest::SLUG_PREFIX.$i,
            'status' => FanclubStatus::Active,
            'approved_at' => now(),
            'plan' => FanclubPlan::Free->value,
            'member_limit' => null,
        ]);
    }

    private function createMembers(Fanclub $fanclub, int $i, int $count): void
    {
        $now = now();

        foreach (array_chunk(range(1, $count), 500) as $chunk) {
            DB::table('users')->insert(array_map(fn (int $n) => [
                'first_name' => 'Last',
                'last_name' => "Test {$i}-{$n}",
                'email' => LoadTest::email($i, $n),
                'email_verified_at' => $now,
                'is_platform_admin' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }

        $userIds = User::query()->where('email', 'like', LoadTest::EMAIL_PREFIX."{$i}-%")->pluck('id');
        foreach ($userIds->chunk(500) as $chunk) {
            DB::table('memberships')->insert($chunk->map(fn (int $id) => [
                'fanclub_id' => $fanclub->id,
                'user_id' => $id,
                'role' => 'member',
                'status' => 'active',
                'advance_access' => 'none',
                'is_club_member' => true,
                'approved_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all());
        }

        // One admin with 2FA for the admin order overview (scenario S0).
        $admin = new User([
            'first_name' => 'Last',
            'last_name' => "Admin {$i}",
            'email' => LoadTest::EMAIL_PREFIX."admin-{$i}@".LoadTest::EMAIL_DOMAIN,
        ]);
        $admin->forceFill([
            'email_verified_at' => $now,
            'two_factor_secret' => (new Google2FA)->generateSecretKey(32),
            'two_factor_confirmed_at' => $now,
        ])->save();

        Membership::create([
            'fanclub_id' => $fanclub->id,
            'user_id' => $admin->id,
            'role' => 'admin',
            'status' => 'active',
            'advance_access' => 'none',
            'is_club_member' => true,
            'approved_at' => $now,
        ]);
    }

    private function createTrip(Fanclub $fanclub, SaveTrip $saveTrip, int $quota): Trip
    {
        $standing = (int) round($quota * 0.6);
        $matchDate = today()->addDays(14);

        return app(CurrentFanclub::class)->runAs($fanclub, fn () => $saveTrip->handle(null, [
            'opponent' => 'Lasttest-Gegner',
            'venue' => 'away',
            'match_date' => $matchDate->toDateString(),
            'kickoff_time' => '15:30',
            'meeting_point' => 'Lasttest',
            'status' => 'published',
            'allocation_mode' => 'quota',
            'waitlist_enabled' => ! $this->option('no-waitlist'),
            'bus_seats' => $quota + 10,
            'bus_price_cents' => 2500,
            'non_member_surcharge_cents' => 500,
            'advance_booking_from' => null,
            'advance_limit' => 1,
            'booking_from' => now()->addMinutes(max(0, (int) $this->option('start-in')))->startOfMinute(),
            'members_only_until' => null,
            'booking_until' => $matchDate->copy()->subDay()->setTime(23, 59),
        ], [
            ['id' => null, 'name' => 'Stehplatz', 'quantity' => $standing, 'price_cents' => 1800],
            ['id' => null, 'name' => 'Sitzplatz', 'quantity' => $quota - $standing, 'price_cents' => 4250],
        ]));
    }

    /** @param  Collection<int, Fanclub>  $fanclubs */
    private function writeSessions($fanclubs): int
    {
        $rows = [];
        $cookieName = config('session.cookie');

        foreach ($fanclubs as $fanclub) {
            [$trip, $memberships] = app(CurrentFanclub::class)->runAs($fanclub, fn () => [
                Trip::query()->with('categories')->latest('id')->first(),
                Membership::query()->get(['user_id', 'role']),
            ]);
            $categories = $trip?->categories->pluck('id')->implode('|') ?? '';

            $members = $memberships->filter(fn (Membership $m) => $m->role->value === 'member')->pluck('user_id')->all();
            $admins = $memberships->filter(fn (Membership $m) => $m->role->value === 'admin')->pluck('user_id')->all();

            DB::table('sessions')->whereIn('user_id', $memberships->pluck('user_id'))->delete();

            foreach (LoadTest::createSessions($members) as $cookie) {
                $rows[] = ['member', $fanclub->slug, $trip?->id, $categories, $cookieName, $cookie];
            }
            foreach (LoadTest::createSessions($admins, [RequireTwoFactor::SESSION_KEY => ':user_id']) as $cookie) {
                $rows[] = ['admin', $fanclub->slug, $trip?->id, $categories, $cookieName, $cookie];
            }
        }

        $path = $this->option('output') ?: storage_path('app/private/loadtest/sessions.csv');
        File::ensureDirectoryExists(dirname($path));
        $handle = fopen($path, 'w');
        fputcsv($handle, ['role', 'slug', 'trip_id', 'category_ids', 'cookie_name', 'cookie'], escape: '');
        foreach ($rows as $row) {
            fputcsv($handle, $row, escape: '');
        }
        fclose($handle);
        chmod($path, 0600);

        $minutes = (int) config('session.lifetime');
        $this->info(count($rows).' Sitzungen ('.config('session.cookie')."), gültig {$minutes} Minuten ab letzter Nutzung: {$path}");
        $this->warn('Die CSV enthält gültige Sitzungen der Testkonten: nicht einchecken, nach dem Test löschen.');

        return self::SUCCESS;
    }
}
