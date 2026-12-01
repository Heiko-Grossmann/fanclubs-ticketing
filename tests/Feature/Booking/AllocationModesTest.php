<?php

use App\Enums\AllocationMode;
use App\Enums\OrderItemStatus;
use App\Mail\OrderConfirmationMail;
use App\Mail\OrderMessageMail;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Trip;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->member = member($this->fanclub);
    $this->admin = fanclubAdmin($this->fanclub);
    $this->trip = Trip::factory()->for($this->fanclub)->inMemberPhase()
        ->withCategories([['Stehplatz', 2, 1800]])
        ->create(['bus_seats' => 6, 'waitlist_enabled' => true]);
});

function orderOf(Trip $trip, $user): Order
{
    return Order::acrossFanclubs()->where('trip_id', $trip->id)->where('user_id', $user->id)->with('items')->sole();
}

function sendBulk($test, string $action, array $orders, array $extra = [])
{
    return actingWithTwoFactor($test->admin)->post(
        "/{$test->fanclub->slug}/admin/fahrten/{$test->trip->id}/bestellungen/aktion",
        ['action' => $action, 'orders' => array_map(fn ($o) => $o->id, $orders), ...$extra],
    );
}

it('offers the three allocation modes with an info tip and stores them', function () {
    $base = "/{$this->fanclub->slug}/admin/fahrten";
    actingWithTwoFactor($this->admin)->get("{$base}/neu")
        ->assertOk()
        ->assertSeeInOrder(['Festes Kontingent', 'Festes Kontingent mit Warteliste', 'Ohne Kontingent'])
        ->assertSee('empfehlen wir die Vergabe ohne Kontingent')
        ->assertDontSee('name="waitlist_enabled"', false);

    foreach ([
        'quota' => [AllocationMode::Quota, false],
        'quota_waitlist' => [AllocationMode::Quota, true],
        'request' => [AllocationMode::Request, false],
    ] as $option => [$mode, $waitlist]) {
        actingWithTwoFactor($this->admin)->post($base, tripPayload(['opponent' => "SV {$option}", 'allocation' => $option, 'allocation_mode' => null, 'waitlist_enabled' => null]))
            ->assertSessionHasNoErrors();
        $trip = Trip::acrossFanclubs()->where('opponent', "SV {$option}")->sole();
        expect($trip->allocation_mode)->toBe($mode)->and($trip->waitlist_enabled)->toBe($waitlist);
    }
});

it('tells members their seats are reserved until the payment request confirms them', function () {
    $this->trip->update(['waitlist_enabled' => false]);

    $this->actingAs($this->member)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz']]))
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'Dein Platz ist vorgemerkt') && str_contains($s, 'mit der Zahlungsaufforderung bestätigt'));

    Mail::assertQueued(OrderConfirmationMail::class, fn ($m) => $m->hasReserved && ! $m->hasWaitlist
        && str_contains($m->render(), 'Vorgemerkte Plätze werden mit der Zahlungsaufforderung bestätigt'));
});

it('puts all tickets on the waitlist as a group when the member wants them only together', function () {
    $this->actingAs($this->member)
        ->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz'], ['Stehplatz'], ['Stehplatz']], overrides: ['keep_together' => '1']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'steht auf der Warteliste'));

    $items = orderOf($this->trip, $this->member)->items;
    expect($items->pluck('status')->unique()->all())->toBe([OrderItemStatus::Waitlisted])
        ->and($items->pluck('waitlist_group')->unique())->toHaveCount(1)
        ->and($items->first()->waitlist_group)->not->toBeNull();

    // the seats stay free for others, and the admin sees the group
    $other = member($this->fanclub);
    $this->actingAs($other)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz'], ['Stehplatz']]))->assertSessionHasNoErrors();
    expect(orderOf($this->trip, $other)->items->pluck('status')->unique()->all())->toBe([OrderItemStatus::Booked]);

    actingWithTwoFactor($this->admin)->get("/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}/bestellungen")
        ->assertSee('nur zusammen (3)');
});

it('reserves free tickets and waitlists the rest when the member allows partial booking', function () {
    $this->actingAs($this->member)
        ->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz'], ['Stehplatz'], ['Stehplatz']], overrides: ['keep_together' => '0']))
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'Deine 2 Plätze sind vorgemerkt') && str_contains($s, '1 Ticket steht auf der Warteliste'));

    expect(orderOf($this->trip, $this->member)->items->pluck('status')->all())
        ->toBe([OrderItemStatus::Booked, OrderItemStatus::Booked, OrderItemStatus::Waitlisted])
        ->and(orderOf($this->trip, $this->member)->items->pluck('waitlist_group')->filter())->toBeEmpty();
});

it('confirms requests without quota as noted', function () {
    $this->trip->update(['allocation_mode' => AllocationMode::Request, 'waitlist_enabled' => false]);

    $this->actingAs($this->member)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz'], ['Stehplatz'], ['Stehplatz']]))
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'Deine Ticketanfrage ist notiert') && str_contains($s, 'Zu- oder Absage'));

    Mail::assertQueued(OrderConfirmationMail::class, fn ($m) => $m->envelope()->subject === 'Deine Ticketanfrage '.orderOf($this->trip, $this->member)->number.' – '.$this->trip->title());
});

it('declines all open requests and waitlisted tickets with one mail per order', function () {
    $this->trip->update(['allocation_mode' => AllocationMode::Request, 'waitlist_enabled' => false]);
    $this->actingAs($this->member)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz', 'Anna', 'A'], ['Stehplatz', 'Ben', 'B']]));
    $order = orderOf($this->trip, $this->member);
    $order->items->first()->forceFill(['status' => OrderItemStatus::Allocated])->saveQuietly();

    $other = member($this->fanclub);
    $this->actingAs($other)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz', 'Cem', 'C']]));
    $otherOrder = orderOf($this->trip, $other);
    $otherOrder->items->first()->forceFill(['status' => OrderItemStatus::Waitlisted])->saveQuietly();

    $nothingOpen = member($this->fanclub);
    $this->actingAs($nothingOpen)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz']]));
    $doneOrder = orderOf($this->trip, $nothingOpen);
    $doneOrder->items->first()->forceFill(['status' => OrderItemStatus::Allocated])->saveQuietly();

    actingWithTwoFactor($this->admin)->get("/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}/bestellungen")
        ->assertSee('Absage senden (offene Anfragen und Warteliste)');

    sendBulk($this, 'decline', [$order, $otherOrder, $doneOrder], ['subject' => 'Leider keine Tickets', 'body' => 'Leider hat es nicht geklappt.'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', fn ($s) => str_contains($s, '2 Bestellungen: Absage gesendet') && str_contains($s, '1 übersprungen'));

    expect(orderOf($this->trip, $this->member)->items->pluck('status')->all())->toBe([OrderItemStatus::Allocated, OrderItemStatus::Rejected])
        ->and(orderOf($this->trip, $other)->items->pluck('status')->all())->toBe([OrderItemStatus::Rejected])
        ->and(orderOf($this->trip, $nothingOpen)->items->pluck('status')->all())->toBe([OrderItemStatus::Allocated])
        ->and(AuditLog::query()->where('action', 'order.declined')->count())->toBe(2);

    Mail::assertQueued(OrderMessageMail::class, 2);
    Mail::assertQueued(OrderMessageMail::class, fn ($m) => $m->hasTo($this->member->email)
        && str_contains($m->body, 'Leider hat es nicht geklappt.') && str_contains($m->body, 'Ben B') && ! str_contains($m->body, 'Anna A'));
});

it('requires subject and text for the decline', function () {
    $this->actingAs($this->member)->post(bookingUrl($this->trip), bookingPayload($this->trip));

    sendBulk($this, 'decline', [orderOf($this->trip, $this->member)])->assertSessionHasErrors(['subject', 'body']);
    expect(OrderItem::acrossFanclubs()->where('status', OrderItemStatus::Rejected)->exists())->toBeFalse();
});
