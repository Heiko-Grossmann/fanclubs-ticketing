<?php

use App\Enums\AdvanceAccess;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\Trip;
use App\Models\TripCategory;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->member = member($this->fanclub);
    $this->trip = Trip::factory()->for($this->fanclub)->inMemberPhase()
        ->withCategories([['Stehplatz', 3, 1800], ['Sitzplatz', 2, 4200]])
        ->create(['bus_seats' => 8]);
});

function availabilityUrl(Trip $trip): string
{
    return "/{$trip->fanclub->slug}/fahrten/{$trip->id}/plaetze";
}

it('links the booking form to the free-seat polling', function () {
    $this->actingAs($this->member)->get("/{$this->fanclub->slug}/fahrten/{$this->trip->id}")
        ->assertOk()
        ->assertSee("fahrten\/{$this->trip->id}\/plaetze", false);
});

it('reports the current free seats while others book', function () {
    $stehplatz = TripCategory::acrossFanclubs()->where('trip_id', $this->trip->id)->where('name', 'Stehplatz')->value('id');

    $this->actingAs($this->member)->getJson(availabilityUrl($this->trip))
        ->assertOk()
        ->assertJsonPath('open', true)
        ->assertJsonPath('maxBus', 3)
        ->assertJsonFragment(['id' => $stehplatz, 'free' => 3, 'available' => true]);

    $other = member($this->fanclub);
    $this->actingAs($other)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Stehplatz'], ['Stehplatz'], ['Stehplatz']], [['Peter', 'Brandt']]))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->member)->getJson(availabilityUrl($this->trip))
        ->assertJsonFragment(['id' => $stehplatz, 'free' => 0, 'available' => false])
        ->assertJsonPath('maxBus', 2)
        ->assertJsonMissingPath('categories.0.price');
});

it('reports a closed booking', function () {
    $this->trip->update(['booking_until' => now()->subMinute()]);

    $this->actingAs($this->member)->getJson(availabilityUrl($this->trip))->assertOk()->assertExactJson(['open' => false]);
});

it('does not reveal the advance phase to members without advance access', function () {
    $this->trip->update(['advance_booking_from' => now()->subHour(), 'booking_from' => now()->addDay(), 'members_only_until' => null]);

    $this->actingAs($this->member)->getJson(availabilityUrl($this->trip))->assertExactJson(['open' => false]);

    Membership::acrossFanclubs()->where('user_id', $this->member->id)->update(['advance_access' => AdvanceAccess::Vip]);
    $this->actingAs($this->member)->getJson(availabilityUrl($this->trip))->assertJsonPath('open', true);
});

it('keeps free seats of other fanclubs and drafts hidden', function () {
    $foreign = Trip::factory()->for(Fanclub::factory())->inMemberPhase()->withCategories()->create();
    $draft = Trip::factory()->for($this->fanclub)->draft()->withCategories()->create();
    $stranger = member(Fanclub::factory()->create());

    $this->actingAs($this->member)->getJson("/{$this->fanclub->slug}/fahrten/{$foreign->id}/plaetze")->assertNotFound();
    $this->actingAs($this->member)->getJson(availabilityUrl($draft))->assertNotFound();
    $this->actingAs($stranger)->getJson(availabilityUrl($this->trip))->assertRedirect();
});
