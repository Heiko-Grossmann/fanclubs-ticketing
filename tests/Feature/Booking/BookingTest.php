<?php

use App\Enums\AdvanceAccess;
use App\Enums\AllocationMode;
use App\Enums\OrderItemStatus;
use App\Enums\OrderItemType;
use App\Mail\OrderConfirmationMail;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\Order;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->member = member($this->fanclub);
    // Member phase running; 3 Stehplatz + 2 Sitzplatz, 8 bus seats → 3 bus-only seats
    $this->trip = Trip::factory()->for($this->fanclub)->inMemberPhase()
        ->withCategories([['Stehplatz', 3, 1800], ['Sitzplatz', 2, 4200]])
        ->create(['bus_seats' => 8, 'bus_price_cents' => 2500]);
});

function setAdvanceAccess(User $user, AdvanceAccess $access): void
{
    Membership::acrossFanclubs()->where('user_id', $user->id)->update(['advance_access' => $access]);
}

function ordersOf(Trip $trip)
{
    return Order::acrossFanclubs()->where('trip_id', $trip->id)->orderBy('id')->get();
}

it('books tickets and bus-only seats in the member phase', function () {
    $this->actingAs($this->member)
        ->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz', 'Jonas', 'Weber'], ['Sitzplatz']], [['Peter', 'Brandt']]))
        ->assertRedirect("/{$this->fanclub->slug}/fahrten/{$this->trip->id}#bestellung")
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'Plätze sind vorgemerkt (Bestellnummer '.now()->year.'-0001) und werden mit der Zahlungsaufforderung bestätigt'));

    $order = ordersOf($this->trip)->sole();
    expect($order->user_id)->toBe($this->member->id)
        ->and($order->number)->toBe(now()->year.'-0001')
        ->and($order->contact_phone)->toBe('0170 1234567')
        ->and($order->consent_at)->not->toBeNull()
        ->and($order->fanclub_id)->toBe($this->fanclub->id);

    $items = itemsOf($this->trip);
    expect($items->pluck('status')->all())->toBe([OrderItemStatus::Booked, OrderItemStatus::Booked, OrderItemStatus::Booked])
        ->and($items->pluck('price_cents')->all())->toBe([4300, 6700, 2500])
        ->and($items[2]->type)->toBe(OrderItemType::BusOnly)
        ->and($items[2]->email)->toBeNull()
        ->and($items->pluck('fanclub_id')->unique()->all())->toBe([$this->fanclub->id]);

    Mail::assertQueued(OrderConfirmationMail::class, fn (OrderConfirmationMail $m) => $m->hasTo($this->member->email)
        && $m->orderNumber === $order->number && count($m->lines) === 3 && $m->total === '135,00 €' && ! $m->isFollowUp);
});

it('adds follow-up bookings to the same order and numbers orders per fanclub', function () {
    $this->actingAs($this->member)->post(bookingUrl($this->trip), bookingPayload($this->trip));
    $this->actingAs($this->member)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Sitzplatz']]))
        ->assertSessionHasNoErrors();

    $other = member($this->fanclub);
    $this->actingAs($other)->post(bookingUrl($this->trip), bookingPayload($this->trip));

    $orders = ordersOf($this->trip);
    expect($orders)->toHaveCount(2)
        ->and($orders->pluck('number')->all())->toBe([now()->year.'-0001', now()->year.'-0002'])
        ->and(itemsOf($this->trip)->where('order_id', $orders[0]->id))->toHaveCount(2);

    Mail::assertQueued(OrderConfirmationMail::class, fn ($m) => $m->isFollowUp);
});

it('refuses bookings outside the booking phases', function (array $state) {
    $this->trip->update($state);

    $this->actingAs($this->member)->post(bookingUrl($this->trip), bookingPayload($this->trip))
        ->assertSessionHasErrors('booking');

    expect(itemsOf($this->trip))->toBeEmpty();
    Mail::assertNothingQueued();
})->with([
    'announced' => fn () => ['advance_booking_from' => null, 'booking_from' => now()->addHour()],
    'closed' => fn () => ['members_only_until' => null, 'booking_until' => now()->subMinute()],
    'draft' => fn () => ['status' => 'draft'],
]);

it('lets only board members and VIPs book in the advance phase, with their own ticket and limit', function () {
    $this->trip->update(['advance_booking_from' => now()->subHour(), 'booking_from' => now()->addDay(), 'members_only_until' => null, 'advance_limit' => 2]);
    $own = fn (User $u) => [['Stehplatz', $u->first_name, $u->last_name]];

    // regular member
    $this->actingAs($this->member)->post(bookingUrl($this->trip), bookingPayload($this->trip, $own($this->member)))
        ->assertSessionHasErrors(['booking' => 'Die Vorabbuchung ist nur für Vorstand und VIPs. Die Buchung für alle Mitglieder startet am '.$this->trip->fresh()->booking_from->isoFormat('dd DD.MM. HH:mm').' Uhr.']);

    $board = member($this->fanclub);
    setAdvanceAccess($board, AdvanceAccess::Board);

    // without own ticket
    $this->actingAs($board)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz', 'Fremd', 'Person']]))
        ->assertSessionHasErrors(['booking' => 'In der Vorabbuchung muss ein Ticket auf deinen eigenen Namen dabei sein.']);

    // bus-only not yet
    $this->actingAs($board)->post(bookingUrl($this->trip), bookingPayload($this->trip, $own($board), [['Peter', 'Brandt']]))
        ->assertSessionHasErrors('booking');

    // above the advance limit
    $this->actingAs($board)->post(bookingUrl($this->trip), bookingPayload($this->trip, [...$own($board), ['Stehplatz'], ['Stehplatz']]))
        ->assertSessionHasErrors(['booking' => 'In der Vorabbuchung sind höchstens 2 Tickets je Person möglich.']);

    // own ticket (name case-insensitive) + one more
    $this->actingAs($board)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz', mb_strtoupper($board->first_name), $board->last_name], ['Sitzplatz']]))
        ->assertSessionHasNoErrors();

    // limit used up
    $this->actingAs($board)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz']]))
        ->assertSessionHasErrors('booking');

    expect(itemsOf($this->trip))->toHaveCount(2);
});

it('books firmly in the advance phase even in request mode', function () {
    $this->trip->update(['allocation_mode' => AllocationMode::Request, 'advance_booking_from' => now()->subHour(), 'booking_from' => now()->addDay(), 'members_only_until' => null]);
    setAdvanceAccess($this->member, AdvanceAccess::Vip);

    $this->actingAs($this->member)
        ->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz', $this->member->first_name, $this->member->last_name]]))
        ->assertSessionHasNoErrors();

    expect(itemsOf($this->trip)->sole()->status)->toBe(OrderItemStatus::Booked);
});

it('allows non-members only after the release', function () {
    $payload = bookingPayload($this->trip, [['Stehplatz', 'Gast', 'Freund', false]]);

    $this->actingAs($this->member)->post(bookingUrl($this->trip), $payload)
        ->assertSessionHasErrors(['booking' => 'Tickets und Busplätze für Nichtmitglieder sind erst nach der Freigabe der Restplätze möglich.']);

    $this->trip->update(['opened_for_non_members_at' => now()->subMinute()]);

    $this->actingAs($this->member)->post(bookingUrl($this->trip), $payload)->assertSessionHasNoErrors();
    expect(itemsOf($this->trip)->sole()->is_member)->toBeFalse();
});

it('limits tickets to 10 per member and trip across bookings', function () {
    $trip = Trip::factory()->for($this->fanclub)->inMemberPhase()->withCategories([['Stehplatz', 30, 1800]])->create();

    $this->actingAs($this->member)->post(bookingUrl($trip), bookingPayload($trip, array_fill(0, 8, ['Stehplatz'])))->assertSessionHasNoErrors();
    $this->actingAs($this->member)->post(bookingUrl($trip), bookingPayload($trip, array_fill(0, 3, ['Stehplatz'])))
        ->assertSessionHasErrors(['booking' => 'Höchstens 10 Tickets je Mitglied und Fahrt (du hast bereits 8). Mehr nur über den Vorstand.']);
    $this->actingAs($this->member)->post(bookingUrl($trip), bookingPayload($trip, array_fill(0, 2, ['Stehplatz'])))->assertSessionHasNoErrors();

    expect(itemsOf($trip))->toHaveCount(10);
});

it('rejects the whole booking when a category is sold out and there is no waitlist', function () {
    $this->actingAs($this->member)
        ->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Sitzplatz'], ['Sitzplatz'], ['Sitzplatz'], ['Stehplatz']]))
        ->assertSessionHasErrors(['booking' => 'Nicht genug freie Plätze (Sitzplatz: noch 2 frei). Bitte passe deine Auswahl an.']);

    expect(itemsOf($this->trip))->toBeEmpty();
});

it('puts tickets beyond the quota on the waitlist when enabled', function () {
    $this->trip->update(['waitlist_enabled' => true]);

    $this->actingAs($this->member)
        ->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Sitzplatz'], ['Sitzplatz'], ['Sitzplatz']]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', fn ($s) => str_contains($s, '1 Ticket steht auf der Warteliste'));

    expect(itemsOf($this->trip)->pluck('status')->all())->toBe([OrderItemStatus::Booked, OrderItemStatus::Booked, OrderItemStatus::Waitlisted]);
    Mail::assertQueued(OrderConfirmationMail::class, fn ($m) => $m->hasWaitlist);
});

it('does not overbook bus-only seats', function () {
    $this->actingAs($this->member)
        ->post(bookingUrl($this->trip), bookingPayload($this->trip, [], [['A', 'A'], ['B', 'B'], ['C', 'C'], ['D', 'D']]))
        ->assertSessionHasErrors(['booking' => 'Nicht genug freie Busplätze ohne Ticket (noch 3 frei).']);

    $this->actingAs($this->member)
        ->post(bookingUrl($this->trip), bookingPayload($this->trip, [], [['A', 'A'], ['B', 'B'], ['C', 'C']]))
        ->assertSessionHasNoErrors();
});

it('counts only held seats: returned and rejected items free their seat', function () {
    $this->actingAs($this->member)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Sitzplatz'], ['Sitzplatz']]));
    itemsOf($this->trip)->first()->forceFill(['status' => OrderItemStatus::Returned])->saveQuietly();

    $other = member($this->fanclub);
    $this->actingAs($other)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Sitzplatz']]))->assertSessionHasNoErrors();
    $this->actingAs($other)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Sitzplatz']]))->assertSessionHasErrors('booking');
});

it('collects requests without limit in request mode', function () {
    $this->trip->update(['allocation_mode' => AllocationMode::Request]);

    $this->actingAs($this->member)
        ->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Sitzplatz'], ['Sitzplatz'], ['Sitzplatz']]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'Deine Ticketanfrage ist notiert'));

    expect(itemsOf($this->trip)->pluck('status')->unique()->all())->toBe([OrderItemStatus::Requested]);
    Mail::assertQueued(OrderConfirmationMail::class, fn ($m) => $m->hasRequests);
});

it('validates the form input', function (array $overrides, string $field) {
    $this->actingAs($this->member)
        ->post(bookingUrl($this->trip), array_replace_recursive(bookingPayload($this->trip), $overrides))
        ->assertSessionHasErrors($field);

    expect(itemsOf($this->trip))->toBeEmpty();
})->with([
    'no consent' => [['consent' => ''], 'consent'],
    'missing ticket e-mail' => [['tickets' => [0 => ['email' => '']]], 'tickets.0.email'],
    'invalid ticket e-mail' => [['tickets' => [0 => ['email' => 'kein-at']]], 'tickets.0.email'],
    'missing last name' => [['tickets' => [0 => ['last_name' => ' ']]], 'tickets.0.last_name'],
    'bad phone' => [['contact_phone' => '<script>'], 'contact_phone'],
    'category of another trip' => [['tickets' => [0 => ['category_id' => '999999']]], 'booking'],
]);

it('requires at least one ticket or bus seat', function () {
    $this->actingAs($this->member)
        ->post(bookingUrl($this->trip), bookingPayload($this->trip, []))
        ->assertSessionHasErrors('tickets');
});

it('refuses bookings from pending members', function () {
    $pending = member($this->fanclub, 'pending');

    $this->actingAs($pending)->post(bookingUrl($this->trip), bookingPayload($this->trip))
        ->assertRedirect("/{$this->fanclub->slug}");

    expect(itemsOf($this->trip))->toBeEmpty();
});

it('shows the order and the follow-up booking on the trip page', function () {
    $this->actingAs($this->member)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz', 'Jonas', 'Weber']]));

    $this->actingAs($this->member)->get("/{$this->fanclub->slug}/fahrten/{$this->trip->id}")
        ->assertOk()
        ->assertSee('Deine Bestellung')
        ->assertSee(now()->year.'-0001')
        ->assertSee('Jonas Weber')
        ->assertSee('Vorgemerkt')
        ->assertSee('Wieder abgeben')
        ->assertSee('Tickets oder Busplätze nachbuchen')
        ->assertSee('2 von 3 frei');

    $this->actingAs($this->member)->get("/{$this->fanclub->slug}")->assertSee('Deine Bestellung');
});
