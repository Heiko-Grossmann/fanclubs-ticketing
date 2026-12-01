<?php

use App\Enums\AdvanceAccess;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\Trip;

beforeEach(function () {
    $this->fanclub = Fanclub::factory()->create();
    $this->member = member($this->fanclub);
});

it('lists published trips up to and including the match day', function () {
    Trip::factory()->for($this->fanclub)->withCategories()->create(['opponent' => 'Später FC']);
    Trip::factory()->for($this->fanclub)->withCategories()->create([
        'opponent' => 'Heute SV',
        'match_date' => today(),
        'kickoff_time' => '20:30',
        'advance_booking_from' => null,
        'booking_from' => now()->subDays(5),
        'members_only_until' => null,
        'booking_until' => now()->subDay(),
    ]);
    Trip::factory()->for($this->fanclub)->create([
        'opponent' => 'Gestern 04',
        'match_date' => today()->subDay(),
        'advance_booking_from' => null,
        'booking_from' => now()->subDays(5),
        'members_only_until' => null,
        'booking_until' => now()->subDays(2),
    ]);
    Trip::factory()->for($this->fanclub)->draft()->create(['opponent' => 'Entwurf SV']);

    $this->actingAs($this->member)->get("/{$this->fanclub->slug}")
        ->assertOk()
        ->assertSeeInOrder(['Heute SV', 'Später FC'])
        ->assertSee('ab 39,00 €') // cheapest category 14 € + bus 25 €
        ->assertDontSee('Gestern 04')
        ->assertDontSee('Entwurf SV');
});

it('shows no trips to pending members', function () {
    $trip = Trip::factory()->for($this->fanclub)->create(['opponent' => 'Später FC']);
    $pending = member($this->fanclub, 'pending');

    $this->actingAs($pending)->get("/{$this->fanclub->slug}")->assertOk()->assertDontSee('Später FC');
    $this->actingAs($pending)->get("/{$this->fanclub->slug}/fahrten/{$trip->id}")->assertRedirect("/{$this->fanclub->slug}");
});

it('shows prices including bus, bus-only seats and the countdown', function () {
    $trip = Trip::factory()->for($this->fanclub)->withCategories()->create(['bus_seats' => 66]);

    $this->actingAs($this->member)->get("/{$this->fanclub->slug}/fahrten/{$trip->id}")
        ->assertOk()
        ->assertSee($trip->opponent)
        ->assertSeeInOrder(['Stehplatz', '43,00 €', 'Sitzplatz', '67,00 €', 'Sitzplatz ermäßigt', '39,00 €'])
        ->assertSee('Busplatz ohne Ticket')
        ->assertSee('6 von 6 frei')
        ->assertSee('30 von 30 frei')
        ->assertSee('Buchung öffnet in')
        ->assertSee($trip->booking_from->isoFormat('dddd, DD.MM.YYYY, HH:mm'));
});

it('shows board members and VIPs their advance booking start', function () {
    $trip = Trip::factory()->for($this->fanclub)->withCategories()->create(['advance_limit' => 2]);
    Membership::acrossFanclubs()->where('user_id', $this->member->id)->update(['advance_access' => AdvanceAccess::Board]);

    $this->actingAs($this->member)->get("/{$this->fanclub->slug}/fahrten/{$trip->id}")
        ->assertSee('Vorabbuchung öffnet in')
        ->assertSee('Als Vorstand kannst du ab diesem Zeitpunkt vorab buchen (max. 2 Tickets')
        ->assertSee($trip->advance_booking_from->isoFormat('dddd, DD.MM.YYYY, HH:mm'));
});

it('hides the advance phase from members without advance access', function () {
    $trip = Trip::factory()->for($this->fanclub)->withCategories([['Stehplatz', 30, 1800]])->create([
        'opponent' => 'Frühstart SV',
        'advance_booking_from' => now()->subHour(),
    ]);
    Membership::factory()->for($this->fanclub)->create(['advance_access' => AdvanceAccess::Vip]);
    $vip = Membership::acrossFanclubs()->where('advance_access', AdvanceAccess::Vip)->first()->user;
    $this->actingAs($vip)->post(bookingUrl($trip), bookingPayload($trip, [['Stehplatz', $vip->first_name, $vip->last_name]]))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->member)->get("/{$this->fanclub->slug}")
        ->assertSee('Frühstart SV')->assertSee('Angekündigt')->assertDontSee('Vorabbuchung');
    $this->actingAs($this->member)->get("/{$this->fanclub->slug}/fahrten/{$trip->id}")
        ->assertOk()
        ->assertSee('Angekündigt')
        ->assertSee('Mitgliederphase')
        ->assertSee('30 von 30 frei')
        ->assertDontSee('Vorab')
        ->assertDontSee('Vorstand und VIPs')
        ->assertDontSee('29 von 30 frei');

    // board members and VIPs still see it
    $this->actingAs($vip)->get("/{$this->fanclub->slug}/fahrten/{$trip->id}")
        ->assertSee('Vorstand und VIPs')->assertSee('29 von 30 frei');

    // from the members phase on, everyone sees the actual free seats
    $this->travelTo($trip->booking_from->addMinute());
    $this->actingAs($this->member)->get("/{$this->fanclub->slug}/fahrten/{$trip->id}")
        ->assertSee('29 von 30 frei')->assertDontSee('Vorstand und VIPs');
});

it('shows the booking form during the member phase', function () {
    $trip = Trip::factory()->for($this->fanclub)->inMemberPhase()->withCategories()->create();

    $this->actingAs($this->member)->get("/{$this->fanclub->slug}/fahrten/{$trip->id}")
        ->assertSee('Tickets bestellen')
        ->assertSee('Mitgliederphase: Es können nur Tickets für Mitglieder gebucht werden.')
        ->assertSee('Verbindlich bestellen')
        ->assertDontSee('Buchung öffnet in');
});

it('shows no booking form to regular members in the advance phase', function () {
    $trip = Trip::factory()->for($this->fanclub)->withCategories()->create([
        'advance_booking_from' => now()->subHour(),
        'booking_from' => now()->addDay(),
    ]);

    $this->actingAs($this->member)->get("/{$this->fanclub->slug}/fahrten/{$trip->id}")
        ->assertDontSee('Verbindlich bestellen')
        ->assertSee('Buchung öffnet in');
});

it('hides drafts and past trips from members but lets admins preview them', function () {
    $draft = Trip::factory()->for($this->fanclub)->draft()->withCategories()->create();
    $past = Trip::factory()->for($this->fanclub)->withCategories()->create([
        'match_date' => today()->subDay(),
        'advance_booking_from' => null,
        'booking_from' => now()->subDays(5),
        'members_only_until' => null,
        'booking_until' => now()->subDays(2),
    ]);
    $admin = fanclubAdmin($this->fanclub);

    foreach ([$draft, $past] as $trip) {
        $this->actingAs($this->member)->get("/{$this->fanclub->slug}/fahrten/{$trip->id}")->assertNotFound();
        $this->actingAs($admin)->get("/{$this->fanclub->slug}/fahrten/{$trip->id}")->assertOk()->assertSee('Vorschau für Admins');
    }
});

it('redirects guests to the login', function () {
    $trip = Trip::factory()->for($this->fanclub)->create();

    $this->get("/{$this->fanclub->slug}/fahrten/{$trip->id}")->assertRedirect("/{$this->fanclub->slug}/anmelden");
});
