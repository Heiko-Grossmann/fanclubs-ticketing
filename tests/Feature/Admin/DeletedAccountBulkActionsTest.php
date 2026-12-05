<?php

use App\Enums\AllocationMode;
use App\Enums\OrderItemStatus;
use App\Mail\OrderMessageMail;
use App\Mail\PaymentReceivedMail;
use App\Mail\PaymentRequestMail;
use App\Models\Fanclub;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Trip;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create([
        'settings' => ['bank' => ['holder' => 'Fanclub e.V.', 'iban' => 'DE89370400440532013000', 'bic' => null]],
    ]);
    $this->admin = fanclubAdmin($this->fanclub, treasurer: true);
});

/** Two orders on the trip; the account behind the second one is deleted afterwards. */
function ordersWithDeletedAccount($test, Trip $trip): array
{
    $orders = [];
    foreach ([member($test->fanclub), member($test->fanclub)] as $user) {
        $test->actingAs($user)->post(bookingUrl($trip), bookingPayload($trip, [['Stehplatz']]))->assertSessionHasNoErrors();
        $orders[] = Order::acrossFanclubs()->where('trip_id', $trip->id)->where('user_id', $user->id)->sole();
    }
    $orders[1]->user->delete();

    return [$orders[0], $orders[1]->fresh()];
}

function bulkOnTrip($test, Trip $trip, string $action, array $orders, array $extra = [])
{
    return actingWithTwoFactor($test->admin)->post(
        "/{$test->fanclub->slug}/admin/fahrten/{$trip->id}/bestellungen/aktion",
        ['action' => $action, 'orders' => array_map(fn ($o) => $o->id, $orders), ...$extra],
    );
}

it('counts a decline for a deleted account as done and says that no mail went out', function () {
    $trip = Trip::factory()->for($this->fanclub)->inMemberPhase()->withCategories([['Stehplatz', 5, 1800]])
        ->create(['bus_seats' => 10, 'allocation_mode' => AllocationMode::Request, 'waitlist_enabled' => false]);
    [$withAccount, $deleted] = ordersWithDeletedAccount($this, $trip);
    expect($deleted->user_id)->toBeNull();
    Mail::fake(); // ignore the booking confirmations

    bulkOnTrip($this, $trip, 'decline', [$withAccount, $deleted], ['subject' => 'Leider keine Tickets', 'body' => 'Es hat nicht gereicht.'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', "2 Bestellungen: Absage gesendet. Ohne E-Mail (Konto gelöscht): {$deleted->number}.");

    expect(OrderItem::acrossFanclubs()->where('order_id', $deleted->id)->value('status'))->toBe(OrderItemStatus::Rejected);
    Mail::assertQueuedCount(1);
    Mail::assertQueued(OrderMessageMail::class, 1);
});

it('names orders without mail for payment requests and payments', function () {
    $trip = Trip::factory()->for($this->fanclub)->inMemberPhase()->withCategories([['Stehplatz', 5, 1800]])
        ->create(['bus_seats' => 10]);
    [$withAccount, $deleted] = ordersWithDeletedAccount($this, $trip);
    Mail::fake(); // ignore the booking confirmations

    bulkOnTrip($this, $trip, 'validate', [$withAccount, $deleted])->assertSessionHasNoErrors();

    bulkOnTrip($this, $trip, 'request_payment', [$withAccount, $deleted], ['due_on' => today()->addDay()->toDateString()])
        ->assertSessionHas('status', "2 Bestellungen: Zahlungsaufforderung gesendet. Ohne E-Mail (Konto gelöscht): {$deleted->number}.");
    Mail::assertQueued(PaymentRequestMail::class, 1);

    bulkOnTrip($this, $trip, 'mark_paid', [$withAccount, $deleted])
        ->assertSessionHas('status', fn ($s) => str_starts_with($s, '2 Bestellungen:') && str_contains($s, "Ohne E-Mail (Konto gelöscht): {$deleted->number}."));
    Mail::assertQueued(PaymentReceivedMail::class, 1);
});

it('still skips messages to deleted accounts, since nothing happens', function () {
    $trip = Trip::factory()->for($this->fanclub)->inMemberPhase()->withCategories([['Stehplatz', 5, 1800]])
        ->create(['bus_seats' => 10]);
    [$withAccount, $deleted] = ordersWithDeletedAccount($this, $trip);

    bulkOnTrip($this, $trip, 'message', [$withAccount, $deleted], ['subject' => 'Info', 'body' => 'Abfahrt 8 Uhr.'])
        ->assertSessionHas('status', fn ($s) => str_starts_with($s, '1 Bestellung: Nachricht gesendet. 1 übersprungen'));
});
