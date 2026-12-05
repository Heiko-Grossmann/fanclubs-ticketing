<?php

namespace Database\Seeders;

use App\Enums\AdvanceAccess;
use App\Enums\AllocationMode;
use App\Models\Fanclub;
use App\Models\MemberListEntry;
use App\Models\Membership;
use App\Models\Trip;
use App\Models\User;
use App\Tenancy\CurrentFanclub;
use Illuminate\Database\Seeder;

/**
 * Local development data only (example.test addresses, no real persons).
 * Login codes appear in storage/logs/laravel.log (MAIL_MAILER=log).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->platformAdmin()->create([
            'first_name' => 'Paula',
            'last_name' => 'Plattform',
            'email' => 'plattform@example.test',
        ]);

        User::factory()->platformSupport()->create([
            'first_name' => 'Sven',
            'last_name' => 'Support',
            'email' => 'support@example.test',
        ]);

        $fanclub = Fanclub::factory()->create([
            'name' => 'Fanclub Nordtribüne Musterstadt',
            'slug' => 'nordtribuene',
        ]);

        $admin = User::factory()->create(['first_name' => 'Frank', 'last_name' => 'Meier', 'email' => 'admin@example.test']);
        Membership::factory()->for($fanclub)->for($admin)->admin()->create(['advance_access' => AdvanceAccess::Board]);

        $member = User::factory()->create(['first_name' => 'Jonas', 'last_name' => 'Weber', 'email' => 'mitglied@example.test']);
        Membership::factory()->for($fanclub)->for($member)->create();

        $board = User::factory()->create(['first_name' => 'Sabine', 'last_name' => 'Krüger', 'email' => 'vorstand@example.test']);
        Membership::factory()->for($fanclub)->for($board)->create(['advance_access' => AdvanceAccess::Board]);

        $vip = User::factory()->create(['first_name' => 'Kai', 'last_name' => 'Neumann', 'email' => 'vip@example.test']);
        Membership::factory()->for($fanclub)->for($vip)->create(['advance_access' => AdvanceAccess::Vip]);

        // Treasurer without admin role: records payments, no access to the admin area (2FA on first visit of /kasse).
        $treasurer = User::factory()->create(['first_name' => 'Petra', 'last_name' => 'Kasse', 'email' => 'kasse@example.test']);
        Membership::factory()->for($fanclub)->for($treasurer)->treasurer()->create();

        $guest = User::factory()->create(['first_name' => 'Tom', 'last_name' => 'Gast', 'email' => 'gast@example.test']);
        Membership::factory()->for($fanclub)->for($guest)->nonMember()->create();

        foreach ([['Marco', 'Schulz'], ['Nina', 'Albrecht']] as [$first, $last]) {
            $user = User::factory()->create(['first_name' => $first, 'last_name' => $last]);
            Membership::factory()->for($fanclub)->for($user)->pending()->create();
        }

        // Member list: neu@example.test is listed but has no account yet (first login activates it).
        app(CurrentFanclub::class)->runAs($fanclub, function (): void {
            foreach ([
                ['Frank', 'Meier', 'admin@example.test'], ['Jonas', 'Weber', 'mitglied@example.test'],
                ['Sabine', 'Krüger', 'vorstand@example.test'], ['Kai', 'Neumann', 'vip@example.test'],
                ['Lena', 'Hofmann', 'neu@example.test'], ['Marco', 'Schulz', null],
            ] as [$first, $last, $email]) {
                MemberListEntry::create(['first_name' => $first, 'last_name' => $last, 'email' => $email]);
            }
        });

        // Trips in different phases, relative to the time of seeding
        $today = today();
        Trip::factory()->for($fanclub)->withCategories()->create([
            'opponent' => 'FC Hafenstadt',
            'non_member_surcharge_cents' => Fanclub::DEFAULT_NON_MEMBER_SURCHARGE_CENTS,
            'match_date' => $today->copy()->addDays(10),
            'advance_booking_from' => $today->copy()->subDays(4)->setTime(18, 0),
            'booking_from' => $today->copy()->subDays(2)->setTime(19, 0),
            'members_only_until' => $today->copy()->addDays(2)->setTime(19, 0),
            'booking_until' => $today->copy()->addDays(6)->setTime(23, 59),
        ]);
        Trip::factory()->for($fanclub)->withCategories([['Stehplatz', 40, 1700], ['Sitzplatz', 10, 3900], ['Sitzplatz ermäßigt', 8, 1200]])->create([
            'opponent' => 'SV Bergland',
            'non_member_surcharge_cents' => Fanclub::DEFAULT_NON_MEMBER_SURCHARGE_CENTS,
            'match_date' => $today->copy()->addDays(17),
            'kickoff_time' => '18:30',
            'allocation_mode' => AllocationMode::Request,
            'advance_limit' => 2,
            'bus_price_cents' => 2200,
            'advance_booking_from' => $today->copy()->addDays(2)->setTime(18, 0),
            'booking_from' => $today->copy()->addDays(4)->setTime(19, 0),
            'members_only_until' => $today->copy()->addDays(8)->setTime(19, 0),
            'booking_until' => $today->copy()->addDays(13)->setTime(23, 59),
        ]);
        Trip::factory()->for($fanclub)->draft()->withCategories()->create([
            'opponent' => 'TSV Talheim',
            'match_date' => $today->copy()->addDays(45),
            'kickoff_time' => null,
            'advance_booking_from' => $today->copy()->addDays(30)->setTime(18, 0),
            'booking_from' => $today->copy()->addDays(32)->setTime(19, 0),
            'members_only_until' => null,
            'booking_until' => $today->copy()->addDays(41)->setTime(23, 59),
        ]);

        Fanclub::factory()->requested()->create([
            'name' => 'Fanclub Südkurve Beispielhausen',
            'slug' => 'suedkurve',
            'contact_email' => 'anfrage@example.test',
        ]);
    }
}
