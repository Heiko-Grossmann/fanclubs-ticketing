<?php

use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Trip;
use App\Support\TripSchedule;

beforeEach(function () {
    $this->fanclub = Fanclub::factory()->create();
    $this->admin = fanclubAdmin($this->fanclub);
    $this->base = "/{$this->fanclub->slug}/admin";
    $this->match = today()->addDays(30);
});

/**
 * @param  array<string, array{0: string, 1?: mixed, 2?: string}>  $dates  field => [mode, days|datetime, time]
 */
function scheduleInput(array $dates): array
{
    $input = [];
    foreach ($dates as $field => $spec) {
        $input["{$field}_mode"] = $spec[0];
        if ($spec[0] === 'relative') {
            $input["{$field}_days"] = (string) $spec[1];
            $input["{$field}_time"] = $spec[2];
        } elseif ($spec[0] === 'date') {
            $input[$field] = $spec[1];
        }
    }

    return $input;
}

function relativeTripPayload($match, array $dates = []): array
{
    return tripPayload([
        'match_date' => $match->toDateString(),
        ...scheduleInput(array_replace([
            'advance_booking_from' => ['relative', 16, '18:00'],
            'booking_from' => ['relative', 14, '19:00'],
            'members_only_until' => ['relative', 10, '19:00'],
            'booking_until' => ['relative', 3, '23:59'],
        ], $dates)),
    ]);
}

function soleTrip(Fanclub $fanclub): Trip
{
    return Trip::acrossFanclubs()->where('fanclub_id', $fanclub->id)->sole();
}

it('resolves "days before the match" into dates and stores the rules', function () {
    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", relativeTripPayload($this->match))
        ->assertSessionHasNoErrors();

    $trip = soleTrip($this->fanclub);
    expect($trip->advance_booking_from->format('Y-m-d H:i'))->toBe($this->match->copy()->subDays(16)->format('Y-m-d').' 18:00')
        ->and($trip->booking_from->format('Y-m-d H:i'))->toBe($this->match->copy()->subDays(14)->format('Y-m-d').' 19:00')
        ->and($trip->members_only_until->format('Y-m-d H:i'))->toBe($this->match->copy()->subDays(10)->format('Y-m-d').' 19:00')
        ->and($trip->booking_until->format('Y-m-d H:i'))->toBe($this->match->copy()->subDays(3)->format('Y-m-d').' 23:59')
        ->and($trip->schedule)->toBe([
            'advance_booking_from' => ['days' => 16, 'time' => '18:00'],
            'booking_from' => ['days' => 14, 'time' => '19:00'],
            'members_only_until' => ['days' => 10, 'time' => '19:00'],
            'booking_until' => ['days' => 3, 'time' => '23:59'],
        ]);
});

it('mixes fixed dates, relative dates and no advance booking or manual release', function () {
    $fixedStart = $this->match->copy()->subDays(12)->setTime(20, 15)->format('Y-m-d\TH:i');

    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", relativeTripPayload($this->match, [
        'advance_booking_from' => ['none'],
        'booking_from' => ['date', $fixedStart],
        'members_only_until' => ['none'],
    ]))->assertSessionHasNoErrors();

    $trip = soleTrip($this->fanclub);
    expect($trip->advance_booking_from)->toBeNull()
        ->and($trip->members_only_until)->toBeNull()
        ->and($trip->booking_from->format('Y-m-d\TH:i'))->toBe($fixedStart)
        ->and($trip->schedule)->toBe(['booking_until' => ['days' => 3, 'time' => '23:59']]);
});

it('moves relative dates along when the match is postponed, fixed dates stay', function () {
    $fixedUntil = $this->match->copy()->subDays(2)->setTime(12, 0)->format('Y-m-d\TH:i');
    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", relativeTripPayload($this->match, [
        'booking_until' => ['date', $fixedUntil],
    ]));
    $trip = soleTrip($this->fanclub);
    $later = $this->match->copy()->addWeek();

    actingWithTwoFactor($this->admin)->put("{$this->base}/fahrten/{$trip->id}", relativeTripPayload($later, [
        'booking_until' => ['date', $fixedUntil],
    ]))->assertSessionHasNoErrors();

    $trip->refresh();
    expect($trip->booking_from->format('Y-m-d H:i'))->toBe($later->copy()->subDays(14)->format('Y-m-d').' 19:00')
        ->and($trip->booking_until->format('Y-m-d\TH:i'))->toBe($fixedUntil);

    $log = AuditLog::where('action', 'trip.updated')->sole();
    expect($log->data)->toHaveKeys(['match_date', 'booking_from', 'advance_booking_from', 'members_only_until'])
        ->not->toHaveKey('booking_until');
});

it('validates relative dates', function (array $dates, string $field) {
    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", relativeTripPayload($this->match, $dates))
        ->assertSessionHasErrors($field);

    expect(Trip::acrossFanclubs()->count())->toBe(0);
})->with([
    'missing days' => [['booking_from' => ['relative', '', '19:00']], 'booking_from_days'],
    'missing time' => [['booking_from' => ['relative', 14, '']], 'booking_from_time'],
    'too many days' => [['booking_from' => ['relative', 400, '19:00']], 'booking_from_days'],
    'advance after booking start' => [['advance_booking_from' => ['relative', 13, '18:00']], 'advance_booking_from'],
    'release after booking end' => [['members_only_until' => ['relative', 2, '19:00']], 'members_only_until'],
    'booking end after kickoff' => [['booking_until' => ['relative', 0, '16:00']], 'booking_until'],
    'no booking start' => [['booking_from' => ['none']], 'booking_from_mode'],
    'unknown mode' => [['booking_until' => ['sometimes']], 'booking_until_mode'],
]);

it('shows the stored modes in the edit form', function () {
    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", relativeTripPayload($this->match, ['advance_booking_from' => ['none']]));
    $trip = soleTrip($this->fanclub);

    actingWithTwoFactor($this->admin)->get("{$this->base}/fahrten/{$trip->id}/bearbeiten")
        ->assertOk()
        ->assertViewHas('schedule', fn (array $s) => $s['advance_booking_from']['mode'] === 'none'
            && $s['booking_from'] === ['mode' => 'relative', 'at' => $trip->booking_from->format('Y-m-d\TH:i'), 'days' => 14, 'time' => '19:00']);
});

it('stores default dates in the settings and prefills new trips with them', function () {
    actingWithTwoFactor($this->admin)->put("{$this->base}/einstellungen", [
        'categories' => [['name' => 'Stehplatz']],
        ...scheduleInput([
            'advance_booking_from' => ['relative', 16, '18:00'],
            'booking_from' => ['relative', 14, '19:00'],
            'members_only_until' => ['none'],
            'booking_until' => ['relative', 3, '23:59'],
        ]),
    ])->assertSessionHasNoErrors();

    expect($this->fanclub->fresh()->defaultTripSchedule())->toBe([
        'advance_booking_from' => ['days' => 16, 'time' => '18:00'],
        'booking_from' => ['days' => 14, 'time' => '19:00'],
        'booking_until' => ['days' => 3, 'time' => '23:59'],
    ]);

    actingWithTwoFactor($this->admin)->get("{$this->base}/fahrten/neu")
        ->assertViewHas('schedule', fn (array $s) => $s['booking_from'] === ['mode' => 'relative', 'at' => '', 'days' => 14, 'time' => '19:00']
            && $s['members_only_until']['mode'] === 'none');
});

it('refuses default dates in the wrong order', function () {
    actingWithTwoFactor($this->admin)->put("{$this->base}/einstellungen", [
        'categories' => [['name' => 'Stehplatz']],
        ...scheduleInput([
            'booking_from' => ['relative', 14, '19:00'],
            'booking_until' => ['relative', 20, '23:59'],
        ]),
    ])->assertSessionHasErrors('booking_until');
});

it('resolves days before the match day', function () {
    expect(TripSchedule::resolve('2027-01-20', 0, '15:00')->format('Y-m-d H:i'))->toBe('2027-01-20 15:00')
        ->and(TripSchedule::resolve('2027-01-20', 21, '19:00')->format('Y-m-d H:i'))->toBe('2026-12-30 19:00')
        ->and(TripSchedule::resolve('2027-01-20', -1, '19:00'))->toBeNull()
        ->and(TripSchedule::resolve('2027-01-20', 3, '25:00'))->toBeNull()
        ->and(TripSchedule::resolve('kein Datum', 3, '19:00'))->toBeNull()
        ->and(TripSchedule::describe(14, '19:00'))->toBe('14 Tage vor dem Spiel um 19:00 Uhr');
});
