<?php

use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Order;
use App\Models\Trip;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->member = member($this->fanclub);
    $this->admin = fanclubAdmin($this->fanclub);
    // Stehplatz 18 € + Bus 25 € = 43 €; non-members +5 €
    $this->trip = Trip::factory()->for($this->fanclub)->inMemberPhase()->withCategories([['Stehplatz', 10, 1800]])
        ->create(['bus_seats' => 15, 'non_member_surcharge_cents' => 500, 'opened_for_non_members_at' => now()->subMinute()]);
    $this->ordersUrl = "/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}";
});

it('charges the surcharge per non-member ticket and bus-only seat', function () {
    $payload = bookingPayload($this->trip, [['Stehplatz', 'Anna', 'Mitglied', true], ['Stehplatz', 'Ben', 'Gast', false]]);
    $payload['bus'] = [['first_name' => 'Cem', 'last_name' => 'Bus', 'is_member' => '0'], ['first_name' => 'Dora', 'last_name' => 'Bus', 'is_member' => '1']];

    $this->actingAs($this->member)->post(bookingUrl($this->trip), $payload)->assertSessionHasNoErrors();

    $items = itemsOf($this->trip);
    expect($items->pluck('price_cents')->all())->toBe([4300, 4800, 3000, 2500])
        ->and($items->pluck('surcharge_cents')->all())->toBe([0, 500, 500, 0])
        ->and(Order::acrossFanclubs()->sole()->openTotalCents())->toBe(14600);

    $this->actingAs($this->member)->get("/{$this->fanclub->slug}/fahrten/{$this->trip->id}")
        ->assertSee('Nichtmitglieder zahlen für die Busfahrt 5,00')
        ->assertSee('Nichtmitglied, inkl. 5,00');
});

it('lets the admin correct the member flag with the price until a payment request is sent', function () {
    $this->actingAs($this->member)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz', 'Fritz', 'Fremd', true]]))
        ->assertSessionHasNoErrors();
    $item = itemsOf($this->trip)->sole();

    actingWithTwoFactor($this->admin)->get("{$this->ordersUrl}/bestellungen")->assertOk()->assertSee('Ist Nichtmitglied');
    actingWithTwoFactor($this->admin)->patch("{$this->ordersUrl}/positionen/{$item->id}", ['action' => 'set_non_member'])
        ->assertSessionHasNoErrors()->assertSessionHas('status', 'Fritz Fremd: jetzt Nichtmitglied, 48,00 €.');

    $item->refresh();
    expect($item->is_member)->toBeFalse()->and($item->price_cents)->toBe(4800)->and($item->surcharge_cents)->toBe(500);
    expect(AuditLog::where('action', 'order_item.member_changed')->sole()->data['price_cents'])->toBe(['from' => 4300, 'to' => 4800]);

    // after the payment request the price is fixed
    $order = Order::acrossFanclubs()->sole();
    $this->fanclub->update(['settings' => ['bank' => ['holder' => 'Fanclub e.V.', 'iban' => 'DE89370400440532013000', 'bic' => 'COBADEFFXXX']]]);
    actingWithTwoFactor($this->admin)->post("{$this->ordersUrl}/bestellungen/aktion", ['action' => 'validate', 'orders' => [$order->id]]);
    actingWithTwoFactor($this->admin)->post("{$this->ordersUrl}/bestellungen/aktion", ['action' => 'request_payment', 'orders' => [$order->id], 'due_on' => today()->addDay()->toDateString()])
        ->assertSessionHasNoErrors();

    actingWithTwoFactor($this->admin)->patch("{$this->ordersUrl}/positionen/{$item->id}", ['action' => 'set_member'])
        ->assertSessionHasErrors('item');
    expect($item->fresh()->price_cents)->toBe(4800);
});

it('sets the surcharge per trip with the fanclub default for new trips', function () {
    $this->fanclub->update(['settings' => [...($this->fanclub->settings ?? []), 'non_member_surcharge_cents' => 700]]);

    actingWithTwoFactor($this->admin)->get("/{$this->fanclub->slug}/admin/fahrten/neu")
        ->assertOk()->assertSee('name="non_member_surcharge"', false)->assertSee('value="7.00"', false);

    actingWithTwoFactor($this->admin)->post("/{$this->fanclub->slug}/admin/fahrten", tripPayload(['non_member_surcharge' => '3.50']))
        ->assertSessionHasNoErrors();

    expect(Trip::acrossFanclubs()->latest('id')->first()->non_member_surcharge_cents)->toBe(350);
});
