<?php

use App\Enums\AdvanceAccess;
use App\Enums\BookingPhase;
use App\Enums\TripStatus;
use App\Models\Trip;
use Carbon\CarbonImmutable;

function phaseTrip(array $attributes = []): Trip
{
    return new Trip(array_replace([
        'status' => TripStatus::Published,
        'match_date' => '2027-01-20',
        'kickoff_time' => '15:30',
        'advance_booking_from' => '2027-01-02 18:00',
        'booking_from' => '2027-01-04 19:00',
        'members_only_until' => '2027-01-08 19:00',
        'booking_until' => '2027-01-15 23:59',
    ], $attributes));
}

function phaseAt(string $time): CarbonImmutable
{
    return CarbonImmutable::parse($time);
}

it('derives the booking phase from the dates', function (string $time, BookingPhase $expected) {
    expect(phaseTrip()->phase(phaseAt($time)))->toBe($expected);
})->with([
    ['2027-01-02 17:59', BookingPhase::Announced],
    ['2027-01-02 18:00', BookingPhase::Advance],
    ['2027-01-04 18:59', BookingPhase::Advance],
    ['2027-01-04 19:00', BookingPhase::Members],
    ['2027-01-08 18:59', BookingPhase::Members],
    ['2027-01-08 19:00', BookingPhase::Open],
    ['2027-01-15 23:58', BookingPhase::Open],
    ['2027-01-15 23:59', BookingPhase::Closed],
]);

it('is a draft regardless of the dates', function () {
    expect(phaseTrip(['status' => TripStatus::Draft])->phase(phaseAt('2027-01-05 12:00')))->toBe(BookingPhase::Draft);
});

it('has no advance phase without an advance date', function () {
    expect(phaseTrip(['advance_booking_from' => null])->phase(phaseAt('2027-01-03 12:00')))->toBe(BookingPhase::Announced);
});

it('stays in the member phase until manual release when no end is set', function () {
    $trip = phaseTrip(['members_only_until' => null]);
    expect($trip->phase(phaseAt('2027-01-14 12:00')))->toBe(BookingPhase::Members);

    $trip->opened_for_non_members_at = '2027-01-06 09:00';
    expect($trip->phase(phaseAt('2027-01-06 08:59')))->toBe(BookingPhase::Members)
        ->and($trip->phase(phaseAt('2027-01-06 09:00')))->toBe(BookingPhase::Open);
});

it('uses the earlier of manual release and configured end', function () {
    $trip = phaseTrip(['opened_for_non_members_at' => '2027-01-05 10:00']);

    expect($trip->nonMembersFrom()->format('Y-m-d H:i'))->toBe('2027-01-05 10:00');
});

it('tells each member when booking opens for them', function () {
    $trip = phaseTrip();
    $before = phaseAt('2027-01-01 12:00');

    expect($trip->bookingOpensFor(AdvanceAccess::Board, $before)->format('Y-m-d H:i'))->toBe('2027-01-02 18:00')
        ->and($trip->bookingOpensFor(AdvanceAccess::Vip, $before)->format('Y-m-d H:i'))->toBe('2027-01-02 18:00')
        ->and($trip->bookingOpensFor(AdvanceAccess::None, $before)->format('Y-m-d H:i'))->toBe('2027-01-04 19:00')
        ->and($trip->bookingOpensFor(AdvanceAccess::None, phaseAt('2027-01-03 12:00'))->format('Y-m-d H:i'))->toBe('2027-01-04 19:00')
        ->and($trip->bookingOpensFor(AdvanceAccess::Board, phaseAt('2027-01-03 12:00')))->toBeNull()
        ->and($trip->bookingOpensFor(AdvanceAccess::None, phaseAt('2027-01-04 19:00')))->toBeNull()
        ->and(phaseTrip(['advance_booking_from' => null])->bookingOpensFor(AdvanceAccess::Board, $before)->format('Y-m-d H:i'))->toBe('2027-01-04 19:00');
});

it('computes the latest booking end from kickoff or end of the match day', function () {
    expect(phaseTrip()->latestBookingEnd()->format('Y-m-d H:i'))->toBe('2027-01-20 15:30')
        ->and(phaseTrip(['kickoff_time' => null])->latestBookingEnd()->format('Y-m-d H:i:s'))->toBe('2027-01-20 23:59:59');
});
