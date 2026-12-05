<?php

use App\Enums\AllocationMode;
use App\Enums\BookingPhase;
use App\Enums\TripStatus;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Trip;
use App\Models\TripCategory;
use App\Tenancy\CurrentFanclub;

beforeEach(function () {
    $this->fanclub = Fanclub::factory()->create();
    $this->admin = fanclubAdmin($this->fanclub);
    $this->base = "/{$this->fanclub->slug}/admin";
});

function tripsOf(Fanclub $fanclub)
{
    return Trip::acrossFanclubs()->where('fanclub_id', $fanclub->id);
}

function categoriesOf(Trip $trip): array
{
    return TripCategory::acrossFanclubs()->where('trip_id', $trip->id)->orderBy('position')
        ->get(['name', 'quantity', 'price_cents', 'position'])->toArray();
}

it('prefills new trips with the default categories in order', function () {
    actingWithTwoFactor($this->admin)->get("{$this->base}/fahrten/neu")
        ->assertOk()
        ->assertViewHas('categories', fn (array $c) => array_column($c, 'name') === ['Stehplatz', 'Sitzplatz', 'Sitzplatz ermäßigt']);
});

it('prefills new trips with the fanclub defaults when configured', function () {
    $this->fanclub->update(['settings' => ['default_trip_categories' => [
        ['name' => 'Gästeblock', 'quantity' => 50, 'price' => '20.00'],
    ]]]);

    actingWithTwoFactor($this->admin)->get("{$this->base}/fahrten/neu")
        ->assertViewHas('categories', fn (array $c) => $c === [['id' => null, 'name' => 'Gästeblock', 'quantity' => 50, 'price' => '20.00']]);
});

it('creates a trip with categories and logs it', function () {
    actingWithTwoFactor($this->admin)
        ->post("{$this->base}/fahrten", tripPayload())
        ->assertRedirect("{$this->base}/fahrten")
        ->assertSessionHasNoErrors();

    $trip = tripsOf($this->fanclub)->sole();
    expect($trip->opponent)->toBe('FC Hafenstadt')
        ->and($trip->status)->toBe(TripStatus::Published)
        ->and($trip->allocation_mode)->toBe(AllocationMode::Quota)
        ->and($trip->waitlist_enabled)->toBeTrue()
        ->and($trip->bus_seats)->toBe(66)
        ->and($trip->bus_price_cents)->toBe(2500)
        ->and($trip->kickoffLabel())->toBe('15:30')
        ->and($trip->booking_from->format('Y-m-d H:i'))->toBe(today()->addDays(7)->setTime(19, 0)->format('Y-m-d H:i'));

    expect(categoriesOf($trip))->toBe([
        ['name' => 'Stehplatz', 'quantity' => 30, 'price_cents' => 1800, 'position' => 0],
        ['name' => 'Sitzplatz', 'quantity' => 20, 'price_cents' => 4250, 'position' => 1],
        ['name' => 'Sitzplatz ermäßigt', 'quantity' => 10, 'price_cents' => 1400, 'position' => 2],
    ]);

    expect(TripCategory::acrossFanclubs()->pluck('fanclub_id')->unique()->all())->toBe([$this->fanclub->id]);

    $log = AuditLog::sole();
    expect($log->action)->toBe('trip.created')
        ->and($log->subject_id)->toBe($trip->id)
        ->and($log->fanclub_id)->toBe($this->fanclub->id);
});

it('allows an open kickoff time and booking until the end of the match day', function () {
    actingWithTwoFactor($this->admin)
        ->post("{$this->base}/fahrten", tripPayload([
            'kickoff_time' => '',
            'booking_until' => today()->addDays(21)->setTime(12, 0)->format('Y-m-d\TH:i'),
        ]))
        ->assertSessionHasNoErrors();

    expect(tripsOf($this->fanclub)->sole()->kickoff_time)->toBeNull();
});

it('validates the order of the booking dates', function (array $overrides, string $field) {
    actingWithTwoFactor($this->admin)
        ->post("{$this->base}/fahrten", tripPayload($overrides))
        ->assertSessionHasErrors($field);

    expect(tripsOf($this->fanclub)->count())->toBe(0);
})->with([
    'advance after booking start' => [['advance_booking_from' => today()->addDays(8)->format('Y-m-d\T10:00')], 'advance_booking_from'],
    'member phase ends before start' => [['members_only_until' => today()->addDays(6)->format('Y-m-d\T10:00')], 'members_only_until'],
    'member phase ends after booking end' => [['members_only_until' => today()->addDays(18)->format('Y-m-d\T10:00')], 'members_only_until'],
    'booking end before start' => [['booking_until' => today()->addDays(6)->format('Y-m-d\T10:00')], 'booking_until'],
    'booking end after kickoff' => [['booking_until' => today()->addDays(21)->format('Y-m-d\T16:00')], 'booking_until'],
    'wrong datetime format' => [['booking_from' => '07.12.2026 19:00'], 'booking_from'],
]);

it('requires enough bus seats for all tickets', function () {
    actingWithTwoFactor($this->admin)
        ->post("{$this->base}/fahrten", tripPayload(['bus_seats' => '59']))
        ->assertSessionHasErrors('categories');
});

it('validates the categories', function (array $categories, string $field) {
    actingWithTwoFactor($this->admin)
        ->post("{$this->base}/fahrten", tripPayload(['categories' => $categories]))
        ->assertSessionHasErrors($field);
})->with([
    'none' => [[], 'categories'],
    'duplicate names' => [[['name' => 'Stehplatz', 'quantity' => 1, 'price' => 1], ['name' => 'stehplatz', 'quantity' => 1, 'price' => 1]], 'categories.1.name'],
    'missing price' => [[['name' => 'Stehplatz', 'quantity' => 1, 'price' => '']], 'categories.0.price'],
    'negative quantity' => [[['name' => 'Stehplatz', 'quantity' => -1, 'price' => 1]], 'categories.0.quantity'],
    'three decimals' => [[['name' => 'Stehplatz', 'quantity' => 1, 'price' => '1.005']], 'categories.0.price'],
]);

it('needs at least one ticket to publish, but not for a draft', function () {
    $empty = [['name' => 'Stehplatz', 'quantity' => 0, 'price' => 18]];

    actingWithTwoFactor($this->admin)
        ->post("{$this->base}/fahrten", tripPayload(['categories' => $empty]))
        ->assertSessionHasErrors('categories');

    actingWithTwoFactor($this->admin)
        ->post("{$this->base}/fahrten", tripPayload(['categories' => $empty, 'status' => 'draft']))
        ->assertSessionHasNoErrors();
});

it('updates a trip and syncs renamed, reordered, removed and new categories', function () {
    $trip = Trip::factory()->for($this->fanclub)->withCategories()->create();
    [$standing, $seated, $reduced] = TripCategory::acrossFanclubs()->where('trip_id', $trip->id)->orderBy('position')->get();

    actingWithTwoFactor($this->admin)
        ->put("{$this->base}/fahrten/{$trip->id}", tripPayload([
            'opponent' => 'SV Bergland',
            'categories' => [
                // swapped order and names, one removed, one new
                ['id' => $seated->id, 'name' => 'Stehplatz', 'quantity' => '25', 'price' => '19'],
                ['id' => $standing->id, 'name' => 'Sitzplatz', 'quantity' => '15', 'price' => '40'],
                ['id' => '', 'name' => 'Gästeblock', 'quantity' => '5', 'price' => '12.5'],
            ],
        ]))
        ->assertRedirect("{$this->base}/fahrten/{$trip->id}/bearbeiten")
        ->assertSessionHasNoErrors();

    expect($trip->fresh()->opponent)->toBe('SV Bergland')
        ->and(categoriesOf($trip))->toBe([
            ['name' => 'Stehplatz', 'quantity' => 25, 'price_cents' => 1900, 'position' => 0],
            ['name' => 'Sitzplatz', 'quantity' => 15, 'price_cents' => 4000, 'position' => 1],
            ['name' => 'Gästeblock', 'quantity' => 5, 'price_cents' => 1250, 'position' => 2],
        ])
        ->and(TripCategory::acrossFanclubs()->find($reduced->id))->toBeNull()
        ->and(TripCategory::acrossFanclubs()->find($seated->id)->name)->toBe('Stehplatz');

    $log = AuditLog::sole();
    expect($log->action)->toBe('trip.updated')
        ->and($log->data['opponent']['to'])->toBe('SV Bergland')
        ->and($log->data)->toHaveKey('categories');
});

it('writes no audit entry when nothing changed', function () {
    $this->travelTo(now()->startOfMinute());
    actingWithTwoFactor($this->admin)->post("{$this->base}/fahrten", tripPayload());
    $trip = tripsOf($this->fanclub)->sole();
    $ids = TripCategory::acrossFanclubs()->orderBy('position')->pluck('id');

    $payload = tripPayload();
    foreach ($payload['categories'] as $i => $category) {
        $payload['categories'][$i]['id'] = (string) $ids[$i];
    }

    actingWithTwoFactor($this->admin)->put("{$this->base}/fahrten/{$trip->id}", $payload)->assertSessionHasNoErrors();

    expect(AuditLog::pluck('action')->all())->toBe(['trip.created']);
});

it('deletes drafts only', function () {
    $draft = Trip::factory()->for($this->fanclub)->draft()->withCategories()->create();
    $published = Trip::factory()->for($this->fanclub)->create();

    actingWithTwoFactor($this->admin)->delete("{$this->base}/fahrten/{$published->id}")->assertSessionHasErrors('trip');
    actingWithTwoFactor($this->admin)->delete("{$this->base}/fahrten/{$draft->id}")->assertRedirect("{$this->base}/fahrten");

    expect(tripsOf($this->fanclub)->pluck('id')->all())->toBe([$published->id])
        ->and(TripCategory::acrossFanclubs()->where('trip_id', $draft->id)->count())->toBe(0)
        ->and(AuditLog::sole()->action)->toBe('trip.deleted');
});

it('opens the remaining seats for non-members during the member phase only', function () {
    $announced = Trip::factory()->for($this->fanclub)->create();
    $running = Trip::factory()->for($this->fanclub)->inMemberPhase()->create();

    actingWithTwoFactor($this->admin)
        ->post("{$this->base}/fahrten/{$announced->id}/nichtmitglieder")
        ->assertSessionHasErrors('trip');

    actingWithTwoFactor($this->admin)
        ->post("{$this->base}/fahrten/{$running->id}/nichtmitglieder")
        ->assertSessionHasNoErrors();

    expect($announced->fresh()->opened_for_non_members_at)->toBeNull()
        ->and($running->fresh()->opened_for_non_members_at)->not->toBeNull()
        ->and($running->fresh()->phase())->toBe(BookingPhase::Open)
        ->and(AuditLog::sole()->action)->toBe('trip.opened_for_non_members');
});

it('lists upcoming and past trips', function () {
    Trip::factory()->for($this->fanclub)->withCategories()->create(['opponent' => 'Zukunft FC']);
    Trip::factory()->for($this->fanclub)->draft()->create(['opponent' => 'Entwurf SV']);
    Trip::factory()->for($this->fanclub)->create([
        'opponent' => 'Gestern 04',
        'match_date' => today()->subDay(),
        'advance_booking_from' => null,
        'booking_from' => now()->subDays(10),
        'members_only_until' => null,
        'booking_until' => now()->subDays(2),
    ]);

    actingWithTwoFactor($this->admin)->get("{$this->base}/fahrten")
        ->assertOk()
        ->assertSeeInOrder(['Kommende Fahrten', 'Zukunft FC', 'Vergangene Fahrten', 'Gestern 04'])
        ->assertSee('Entwurf SV');
});

it('denies members access to trip administration', function () {
    $trip = Trip::factory()->for($this->fanclub)->create();
    $member = member($this->fanclub);

    actingWithTwoFactor($member)->get("{$this->base}/fahrten")->assertForbidden();
    actingWithTwoFactor($member)->post("{$this->base}/fahrten", tripPayload())->assertForbidden();
    actingWithTwoFactor($member)->put("{$this->base}/fahrten/{$trip->id}", tripPayload())->assertForbidden();
});

it('saves the default categories in the fanclub settings', function () {
    actingWithTwoFactor($this->admin)
        ->put("{$this->base}/einstellungen", ['categories' => [
            ['name' => 'Sitzplatz', 'quantity' => '', 'price' => '39.9'],
            ['name' => 'Stehplatz', 'quantity' => '40', 'price' => ''],
        ]])
        ->assertSessionHasNoErrors();

    expect($this->fanclub->fresh()->defaultTripCategories())->toBe([
        ['name' => 'Sitzplatz', 'quantity' => null, 'price' => '39.90'],
        ['name' => 'Stehplatz', 'quantity' => 40, 'price' => null],
    ])->and(AuditLog::sole()->action)->toBe('settings.updated');

    actingWithTwoFactor($this->admin)
        ->put("{$this->base}/einstellungen", ['categories' => [['name' => 'A'], ['name' => 'a']]])
        ->assertSessionHasErrors('categories.1.name');
});

it('keeps the trip context strict for categories', function () {
    $trip = Trip::factory()->for($this->fanclub)->withCategories()->create();

    expect(app(CurrentFanclub::class)->runAs($this->fanclub, fn () => $trip->categories()->count()))->toBe(3);
});

it('preselects a home game for new trips, listed first', function () {
    actingWithTwoFactor($this->admin)->get("{$this->base}/fahrten/neu")
        ->assertOk()
        ->assertSeeInOrder(['<option value="home" selected', '<option value="away"'], false);
});
