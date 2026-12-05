<?php

use App\Http\Middleware\RequireTwoFactor;
use App\Mail\LoginCodeMail;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Models\TripCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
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
 * Active fanclub admin with confirmed 2FA (optionally also treasurer, who records payments).
 */
function fanclubAdmin(Fanclub $fanclub, bool $treasurer = false): User
{
    $user = User::factory()->withTwoFactor()->create();
    Membership::factory()->for($fanclub)->for($user)->admin()->create(['is_treasurer' => $treasurer]);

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
        'non_member_surcharge' => '5.00',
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
 * Booking form input for a trip: tickets as [category name, first, last, is_member], bus as [first, last].
 *
 * @param  list<array{0: string, 1?: string, 2?: string, 3?: bool}>  $tickets
 * @param  list<array{0: string, 1: string}>  $bus
 * @return array<string, mixed>
 */
function bookingPayload(Trip $trip, array $tickets = [['Stehplatz']], array $bus = [], array $overrides = []): array
{
    $categories = TripCategory::acrossFanclubs()->where('trip_id', $trip->id)->pluck('id', 'name');
    static $n = 0;

    return array_replace([
        'tickets' => array_map(function (array $t) use ($categories, &$n) {
            $n++;

            return [
                'category_id' => (string) ($categories[$t[0]] ?? $t[0]),
                'first_name' => $t[1] ?? "Vorname{$n}",
                'last_name' => $t[2] ?? 'Muster',
                'email' => "ticket{$n}@example.test",
                'is_member' => ($t[3] ?? true) ? '1' : '0',
            ];
        }, $tickets),
        'bus' => array_map(fn (array $b) => ['first_name' => $b[0], 'last_name' => $b[1], 'is_member' => '1'], $bus),
        'contact_phone' => '0170 1234567',
        'consent' => '1',
    ], $overrides);
}

function bookingUrl(Trip $trip): string
{
    return '/'.Fanclub::find($trip->fanclub_id)->slug."/fahrten/{$trip->id}/buchen";
}

/**
 * @return Collection<int, OrderItem>
 */
function itemsOf(Trip $trip): Collection
{
    return OrderItem::acrossFanclubs()->where('trip_id', $trip->id)->orderBy('id')->get();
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
