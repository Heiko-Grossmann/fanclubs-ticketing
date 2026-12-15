<?php

use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\Trip;
use App\Support\LaunchSlots;
use App\Support\TripSchedule;
use App\Tenancy\CurrentFanclub;

beforeEach(function () {
    config(['platform.launch_slot_capacity' => 5]);
    $this->fanclub = Fanclub::factory()->create(['name' => 'Eigener Fanclub']);
    $this->admin = fanclubAdmin($this->fanclub);
    Membership::factory()->count(2)->for($this->fanclub)->create();
    $this->own = Membership::acrossFanclubs()->where('fanclub_id', $this->fanclub->id)->where('is_club_member', true)->count();
    $this->base = "/{$this->fanclub->slug}/admin";
    $this->day = today()->addDays(7);
});

/** Another fanclub with that many members and a published trip starting at the given time on day 7. */
function busyFanclub(int $members, string $time = '19:00', array $trip = [], array $fanclub = []): Fanclub
{
    app(CurrentFanclub::class)->set(null); // still set after a request in the same test
    $other = Fanclub::factory()->create(['name' => 'Geheimer Fanclub', ...$fanclub]);
    Membership::factory()->count($members)->for($other)->create();
    Trip::factory()->for($other)->create(['booking_from' => today()->addDays(7)->setTimeFromTimeString($time), ...$trip]);

    return $other;
}

function startAt(string $time, int $days = 7): string
{
    return today()->addDays($days)->format('Y-m-d').'T'.$time;
}

it('only accepts times in the 30-minute grid', function (string $field, string $value) {
    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", tripPayload([$field => $value]))
        ->assertSessionHasErrors($field);

    expect(Trip::acrossFanclubs()->count())->toBe(0);
})->with([
    ['advance_booking_from', fn () => startAt('18:07', 5)],
    ['booking_from', fn () => startAt('19:15')],
    ['members_only_until', fn () => startAt('23:59', 11)],
    ['booking_until', fn () => startAt('20:45', 17)],
]);

it('checks the grid for relative dates and the defaults in the settings', function () {
    $relative = ['booking_from_mode' => 'relative', 'booking_from_days' => '14', 'booking_from_time' => '19:10'];

    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", tripPayload($relative))
        ->assertSessionHasErrors('booking_from_time');
    actingWithTwoFactor($this->admin)->put("{$this->base}/einstellungen", ['categories' => [['name' => 'Stehplatz']], ...$relative])
        ->assertSessionHasErrors('booking_from_time');
});

it('offers 23:59 only for the booking end', function () {
    expect(TripSchedule::times('booking_until'))->toHaveCount(49)->toContain('23:59')
        ->and(TripSchedule::times('booking_from'))->toHaveCount(48)->not->toContain('23:59')
        ->and(TripSchedule::times('booking_from', ['18:07']))->toContain('18:07');
});

it('keeps stored times off the grid until they are changed', function () {
    $trip = Trip::factory()->for($this->fanclub)->withCategories()->create(['booking_from' => startAt('19:07')]);
    $url = "{$this->base}/fahrten/{$trip->id}";

    actingWithTwoFactor($this->admin)->get("{$url}/bearbeiten")->assertOk()->assertSee('19:07 (bisher)');
    actingWithTwoFactor($this->admin)->put($url, tripPayload(['booking_from' => startAt('19:07')]))->assertSessionHasNoErrors();
    actingWithTwoFactor($this->admin)->put($url, tripPayload(['booking_from' => startAt('19:08')]))->assertSessionHasErrors('booking_from');
});

it('asks for date and time if one of them is missing', function () {
    actingWithTwoFactor($this->admin)
        ->post("{$this->base}/fahrten", tripPayload(['advance_booking_from_mode' => 'date', 'advance_booking_from' => startAt('')]))
        ->assertSessionHasErrors(['advance_booking_from' => 'Bitte gib Datum und Uhrzeit an.']);
});

it('refuses a full window and names free ones, but no other fanclub', function () {
    busyFanclub(3);

    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", tripPayload(['booking_from' => startAt('19:00')]))
        ->assertSessionHasErrors('booking_from');

    $message = session('errors')->first('booking_from');
    expect($message)->toContain('18:30')->toContain('19:30')->not->toContain('Geheimer')
        ->and(Trip::acrossFanclubs()->where('fanclub_id', $this->fanclub->id)->count())->toBe(0);

    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", tripPayload(['booking_from' => startAt('19:30')]))
        ->assertSessionHasNoErrors();
});

it('fills a window up to the capacity', function () {
    busyFanclub(5 - $this->own);

    expect(LaunchSlots::fullTimes($this->fanclub, $this->day))->toBe([]);
    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", tripPayload(['booking_from' => startAt('19:00')]))
        ->assertSessionHasNoErrors();
});

it('counts only active club members of active fanclubs with published trips', function (Closure $setUp) {
    $setUp();

    expect(LaunchSlots::fullTimes($this->fanclub, $this->day))->toBe([]);
})->with([
    'draft' => fn () => busyFanclub(5, trip: ['status' => 'draft']),
    'suspended fanclub' => fn () => busyFanclub(5, fanclub: ['status' => 'suspended']),
    'other day' => fn () => busyFanclub(5, trip: ['booking_from' => today()->addDays(8)->setTime(19, 0)]),
    'non-members and pending' => function () {
        $other = busyFanclub(0);
        Membership::factory()->count(5)->for($other)->nonMember()->create();
        Membership::factory()->count(5)->for($other)->pending()->create();
    },
]);

it('counts times off the grid in their window and a fanclub with two trips once', function () {
    $other = busyFanclub(3, '19:07');
    expect(LaunchSlots::fullTimes($this->fanclub, $this->day))->toBe(['19:00']);

    config(['platform.launch_slot_capacity' => $this->own + 3]);
    Trip::factory()->for($other)->create(['booking_from' => startAt('19:00')]);
    expect(LaunchSlots::fullTimes($this->fanclub, $this->day))->toBe([]);
});

it('lets a fanclub larger than the capacity start in an empty window', function () {
    config(['platform.launch_slot_capacity' => 1]);

    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", tripPayload())->assertSessionHasNoErrors();
    // The own trip never blocks the own fanclub.
    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", tripPayload())->assertSessionHasNoErrors();
});

it('has no limit with capacity 0', function () {
    config(['platform.launch_slot_capacity' => 0]);
    busyFanclub(5);

    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", tripPayload())->assertSessionHasNoErrors();
});

it('checks drafts only when they are published', function () {
    busyFanclub(5);

    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", tripPayload(['status' => 'draft']))->assertSessionHasNoErrors();
    $trip = Trip::acrossFanclubs()->where('fanclub_id', $this->fanclub->id)->sole();

    actingWithTwoFactor($this->admin)->put("{$this->base}/fahrten/{$trip->id}", tripPayload(['status' => 'published']))
        ->assertSessionHasErrors('booking_from');
});

it('keeps the window of a published trip when other fields change', function () {
    $trip = Trip::factory()->for($this->fanclub)->withCategories()->create(['booking_from' => startAt('19:00')]);
    busyFanclub(5);

    actingWithTwoFactor($this->admin)->put("{$this->base}/fahrten/{$trip->id}", tripPayload(['opponent' => 'SV Neu']))
        ->assertSessionHasNoErrors();
    actingWithTwoFactor($this->admin)->getJson("{$this->base}/fahrten/startzeiten?datum={$this->day->toDateString()}&fahrt={$trip->id}")
        ->assertExactJson(['full' => []]);
});

it('saves a postponed match despite a full window and warns', function () {
    $relative = fn (int $matchInDays) => tripPayload([
        'match_date' => today()->addDays($matchInDays)->toDateString(),
        'booking_from_mode' => 'relative', 'booking_from_days' => '14', 'booking_from_time' => '19:00',
        'advance_booking_from_mode' => 'none', 'members_only_until_mode' => 'none',
        'booking_until_mode' => 'relative', 'booking_until_days' => '3', 'booking_until_time' => '23:59',
    ]);
    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", $relative(28))->assertSessionHasNoErrors();
    $trip = Trip::acrossFanclubs()->where('fanclub_id', $this->fanclub->id)->sole();
    busyFanclub(5);

    actingWithTwoFactor($this->admin)->put("{$this->base}/fahrten/{$trip->id}", $relative(21))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('warning', fn (string $text) => str_contains($text, 'mit dem Spieldatum verschoben') && str_contains($text, '18:30'));
    expect($trip->fresh()->booking_from->format('Y-m-d\TH:i'))->toBe(startAt('19:00'));

    $this->followingRedirects()->put("{$this->base}/fahrten/{$trip->id}", $relative(21))->assertOk();
});

it('lists full windows for the form without names and only for admins', function () {
    busyFanclub(5);
    $url = "{$this->base}/fahrten/startzeiten?datum={$this->day->toDateString()}";

    actingWithTwoFactor($this->admin)->getJson($url)->assertOk()->assertExactJson(['full' => ['19:00']]);
    actingWithTwoFactor($this->admin)->getJson("{$this->base}/fahrten/startzeiten?datum=morgen")->assertUnprocessable();
    actingWithTwoFactor(member($this->fanclub))->getJson($url)->assertForbidden();
});
