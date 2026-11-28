<?php

namespace Database\Seeders;

use App\Enums\AdvanceAccess;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;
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

        foreach ([['Marco', 'Schulz'], ['Nina', 'Albrecht']] as [$first, $last]) {
            $user = User::factory()->create(['first_name' => $first, 'last_name' => $last]);
            Membership::factory()->for($fanclub)->for($user)->pending()->create();
        }

        Fanclub::factory()->requested()->create([
            'name' => 'Fanclub Südkurve Beispielhausen',
            'slug' => 'suedkurve',
            'contact_email' => 'anfrage@example.test',
        ]);
    }
}
