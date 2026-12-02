<?php

use App\Actions\SaveTrip;
use App\Enums\OrderItemStatus;
use App\Models\Fanclub;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Tenancy\CurrentFanclub;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->trip = Trip::factory()->for($this->fanclub)->inMemberPhase()
        ->withCategories([['Stehplatz', 2, 1800]])
        ->create(['bus_seats' => 10, 'waitlist_enabled' => true]);

    foreach ([2, 2] as $tickets) {
        $this->actingAs(member($this->fanclub))
            ->post(bookingUrl($this->trip), bookingPayload($this->trip, array_fill(0, $tickets, ['Stehplatz'])))
            ->assertSessionHasNoErrors();
    }
});

function switchWaitlist(Trip $trip, bool $enabled): Trip
{
    return app(CurrentFanclub::class)->runAs($trip->fanclub, function () use ($trip, $enabled) {
        $trip = Trip::query()->with('categories')->findOrFail($trip->id);
        $rows = $trip->categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'quantity' => $c->quantity, 'price_cents' => $c->price_cents])->all();

        return app(SaveTrip::class)->handle($trip, ['waitlist_enabled' => $enabled], $rows);
    });
}

function waitingTickets(Trip $trip)
{
    return OrderItem::acrossFanclubs()->where('trip_id', $trip->id)->where('status', OrderItemStatus::Waitlisted);
}

it('does not switch the waitlist off while tickets are waiting', function () {
    expect(waitingTickets($this->trip)->count())->toBe(2);

    expect(fn () => switchWaitlist($this->trip, false))
        ->toThrow(ValidationException::class, 'Auf der Warteliste stehen noch 2 Tickets');
    expect($this->trip->fresh()->waitlist_enabled)->toBeTrue();

    // after declining them (bulk action "Absage senden") it works
    waitingTickets($this->trip)->update(['status' => OrderItemStatus::Rejected]);
    expect(switchWaitlist($this->trip, false)->waitlist_enabled)->toBeFalse();

    // switching it on again is always possible
    expect(switchWaitlist($this->trip, true)->waitlist_enabled)->toBeTrue();
});

it('shows the message on the trip form', function () {
    $admin = fanclubAdmin($this->fanclub);
    $trip = $this->trip->fresh('categories');
    $payload = tripPayload([
        'allocation' => 'quota',
        'allocation_mode' => null,
        'waitlist_enabled' => null,
        'match_date' => $trip->match_date->toDateString(),
        'bus_seats' => (string) $trip->bus_seats,
        'categories' => $trip->categories->map(fn ($c) => ['id' => (string) $c->id, 'name' => $c->name, 'quantity' => (string) $c->quantity, 'price' => (string) ($c->price_cents / 100)])->all(),
    ]);

    actingWithTwoFactor($admin)->put("/{$this->fanclub->slug}/admin/fahrten/{$trip->id}", $payload)
        ->assertSessionHasErrors(['allocation_mode' => 'Auf der Warteliste stehen noch 2 Tickets. Teile sie zuerst zu oder sende ihnen eine Absage (Bestellübersicht → „Absage senden“), dann kannst du die Warteliste abschalten.']);
});
