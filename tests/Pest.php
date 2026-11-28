<?php

use App\Http\Middleware\RequireTwoFactor;
use App\Mail\LoginCodeMail;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run against the Sail MariaDB "testing" database and are
| reset between tests via RefreshDatabase.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Active fanclub admin with confirmed 2FA.
 */
function fanclubAdmin(Fanclub $fanclub): User
{
    $user = User::factory()->withTwoFactor()->create();
    Membership::factory()->for($fanclub)->for($user)->admin()->create();

    return $user;
}

function member(Fanclub $fanclub, string $state = 'active'): User
{
    $user = User::factory()->create();
    $factory = Membership::factory()->for($fanclub)->for($user);
    ($state === 'active' ? $factory : $factory->{$state}())->create();

    return $user;
}

/**
 * Log in as the user and mark 2FA as passed for this session.
 */
function actingWithTwoFactor(User $user): TestCase
{
    return test()->actingAs($user)->withSession([RequireTwoFactor::SESSION_KEY => $user->getKey()]);
}

/**
 * Valid form input for creating/updating a trip (booking not yet open).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function tripPayload(array $overrides = []): array
{
    $at = fn (int $days, int $hour, int $minute = 0) => today()->addDays($days)->setTime($hour, $minute)->format('Y-m-d\TH:i');

    return array_replace([
        'opponent' => 'FC Hafenstadt',
        'venue' => 'away',
        'match_date' => today()->addDays(21)->toDateString(),
        'kickoff_time' => '15:30',
        'meeting_point' => 'Busbahnhof, Abfahrt 08:45 Uhr',
        'status' => 'published',
        'allocation_mode' => 'quota',
        'waitlist_enabled' => '1',
        'bus_seats' => '66',
        'bus_price' => '25.00',
        'advance_booking_from' => $at(5, 18),
        'advance_limit' => '1',
        'booking_from' => $at(7, 19),
        'members_only_until' => $at(11, 19),
        'booking_until' => $at(17, 23, 59),
        'categories' => [
            ['id' => '', 'name' => 'Stehplatz', 'quantity' => '30', 'price' => '18'],
            ['id' => '', 'name' => 'Sitzplatz', 'quantity' => '20', 'price' => '42.50'],
            ['id' => '', 'name' => 'Sitzplatz ermäßigt', 'quantity' => '10', 'price' => '14'],
        ],
    ], $overrides);
}

/**
 * Request a login code via HTTP (Mail must be faked) and return the code from the mail.
 */
function requestLoginCode(string $loginUrl, string $email): string
{
    test()->post($loginUrl, ['email' => $email]);

    $code = null;
    Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code, $email): bool {
        if ($mail->hasTo($email)) {
            $code = $mail->code;
        }

        return true;
    });

    return $code;
}
