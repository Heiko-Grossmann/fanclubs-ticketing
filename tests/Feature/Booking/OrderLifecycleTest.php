<?php

use App\Enums\AllocationMode;
use App\Enums\OrderItemStatus;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Models\TripCategory;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->member = member($this->fanclub);
    $this->admin = fanclubAdmin($this->fanclub);
    $this->trip = Trip::factory()->for($this->fanclub)->inMemberPhase()
        ->withCategories([['Stehplatz', 3, 1800], ['Sitzplatz', 1, 4200]])
        ->create(['bus_seats' => 6]);
    $this->base = "/{$this->fanclub->slug}/fahrten/{$this->trip->id}/positionen";
    $this->adminBase = "/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}/positionen";
});

function bookOne($test, array $tickets = [['Stehplatz']], $user = null): OrderItem
{
    $test->actingAs($user ?? $test->member)->post(bookingUrl($test->trip), bookingPayload($test->trip, $tickets))->assertSessionHasNoErrors();

    return itemsOf($test->trip)->last();
}

function setStatus(OrderItem $item, OrderItemStatus $status): void
{
    $item->forceFill(['status' => $status])->saveQuietly();
}

it('lets members change the ticket e-mail until the ticket is assigned, logged and flagged', function () {
    $item = bookOne($this);

    $this->actingAs($this->member)->patch("{$this->base}/{$item->id}/email", ['email' => 'Neu@Example.test'])
        ->assertSessionHasNoErrors();

    $item->refresh();
    expect($item->email)->toBe('neu@example.test')
        ->and($item->email_changed_at)->not->toBeNull();

    $log = AuditLog::where('action', 'order_item.email_changed')->sole();
    expect($log->user_id)->toBe($this->member->id)
        ->and($log->data['email']['to'])->toBe('neu@example.test');

    setStatus($item, OrderItemStatus::Assigned);
    $this->actingAs($this->member)->patch("{$this->base}/{$item->id}/email", ['email' => 'spaet@example.test'])
        ->assertSessionHasErrors('item');
    expect($item->fresh()->email)->toBe('neu@example.test');
});

it('does not let members touch items of other members', function () {
    $item = bookOne($this);
    $other = member($this->fanclub);

    $this->actingAs($other)->patch("{$this->base}/{$item->id}/email", ['email' => 'x@example.test'])->assertNotFound();
    $this->actingAs($other)->post("{$this->base}/{$item->id}/abgeben")->assertNotFound();

    expect($item->fresh()->status)->toBe(OrderItemStatus::Booked);
});

it('requests a return for held items; the admin confirms and the seat becomes free', function () {
    $item = bookOne($this, [['Sitzplatz']]);
    setStatus($item, OrderItemStatus::Paid);

    $this->actingAs($this->member)->post("{$this->base}/{$item->id}/abgeben")->assertSessionHasNoErrors();
    $item->refresh();
    expect($item->status)->toBe(OrderItemStatus::ReturnRequested)
        ->and($item->status_before_return)->toBe(OrderItemStatus::Paid);

    // seat still held until confirmed
    $other = member($this->fanclub);
    $this->actingAs($other)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Sitzplatz']]))->assertSessionHasErrors('booking');

    actingWithTwoFactor($this->admin)->patch("{$this->adminBase}/{$item->id}", ['action' => 'confirm_return'])->assertSessionHasNoErrors();
    expect($item->fresh()->status)->toBe(OrderItemStatus::Returned)
        ->and($item->fresh()->status_before_return)->toBeNull();

    $this->actingAs($other)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Sitzplatz']]))->assertSessionHasNoErrors();
    expect(AuditLog::pluck('action')->all())->toContain('order_item.return_requested', 'order_item.confirm_return');
});

it('restores the previous status when the admin declines a return', function () {
    $item = bookOne($this);
    setStatus($item, OrderItemStatus::PaymentPending);
    $this->actingAs($this->member)->post("{$this->base}/{$item->id}/abgeben");

    actingWithTwoFactor($this->admin)->patch("{$this->adminBase}/{$item->id}", ['action' => 'decline_return'])->assertSessionHasNoErrors();

    expect($item->fresh()->status)->toBe(OrderItemStatus::PaymentPending);
});

it('does not allow giving back assigned tickets', function () {
    $item = bookOne($this);
    setStatus($item, OrderItemStatus::Assigned);

    $this->actingAs($this->member)->post("{$this->base}/{$item->id}/abgeben")->assertSessionHasErrors('item');
    expect($item->fresh()->status)->toBe(OrderItemStatus::Assigned);
});

it('lets members withdraw open requests immediately', function () {
    $this->trip->update(['allocation_mode' => AllocationMode::Request]);
    $item = bookOne($this);

    $this->actingAs($this->member)->post("{$this->base}/{$item->id}/abgeben")->assertSessionHasNoErrors();

    expect($item->fresh()->status)->toBe(OrderItemStatus::Withdrawn)
        ->and(AuditLog::sole()->action)->toBe('order_item.withdrawn');
});

it('lets the admin allocate, waitlist and reject requests within the quota', function () {
    $this->trip->update(['allocation_mode' => AllocationMode::Request]);
    $first = bookOne($this, [['Sitzplatz']]);
    $second = bookOne($this, [['Sitzplatz']], member($this->fanclub));

    actingWithTwoFactor($this->admin)->patch("{$this->adminBase}/{$first->id}", ['action' => 'allocate'])->assertSessionHasNoErrors();
    actingWithTwoFactor($this->admin)->patch("{$this->adminBase}/{$second->id}", ['action' => 'allocate'])
        ->assertSessionHasErrors(['item' => 'In der Kategorie Sitzplatz ist kein Platz mehr frei.']);
    actingWithTwoFactor($this->admin)->patch("{$this->adminBase}/{$second->id}", ['action' => 'waitlist'])->assertSessionHasNoErrors();
    actingWithTwoFactor($this->admin)->patch("{$this->adminBase}/{$second->id}", ['action' => 'waitlist'])->assertSessionHasErrors('item');
    actingWithTwoFactor($this->admin)->patch("{$this->adminBase}/{$second->id}", ['action' => 'reject'])->assertSessionHasNoErrors();

    expect($first->fresh()->status)->toBe(OrderItemStatus::Allocated)
        ->and($second->fresh()->status)->toBe(OrderItemStatus::Rejected);
});

it('moves waitlisted tickets up in quota mode when a seat is free', function () {
    $this->trip->update(['waitlist_enabled' => true]);
    $held = bookOne($this, [['Sitzplatz']]);
    $waiting = bookOne($this, [['Sitzplatz']], member($this->fanclub));
    expect($waiting->status)->toBe(OrderItemStatus::Waitlisted);

    actingWithTwoFactor($this->admin)->patch("{$this->adminBase}/{$waiting->id}", ['action' => 'allocate'])->assertSessionHasErrors('item');

    setStatus($held, OrderItemStatus::Returned);
    actingWithTwoFactor($this->admin)->patch("{$this->adminBase}/{$waiting->id}", ['action' => 'allocate'])->assertSessionHasNoErrors();

    expect($waiting->fresh()->status)->toBe(OrderItemStatus::Booked);
});

it('shows the orders and occupancy to the admin', function () {
    bookOne($this, [['Stehplatz', 'Jonas', 'Weber']]);

    actingWithTwoFactor($this->admin)->get("/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}/bestellungen")
        ->assertOk()
        ->assertSee(now()->year.'-0001')
        ->assertSee('Jonas Weber')
        ->assertSee('1 / 3 vergeben');
});

it('denies members the admin order actions', function () {
    $item = bookOne($this);

    actingWithTwoFactor($this->member)->patch("{$this->adminBase}/{$item->id}", ['action' => 'reject'])->assertForbidden();
});

it('protects booked seats when the trip is edited', function () {
    bookOne($this, [['Stehplatz'], ['Stehplatz'], ['Sitzplatz']]);
    $categories = TripCategory::acrossFanclubs()->where('trip_id', $this->trip->id)->orderBy('position')->get();
    $url = "/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}";
    $rows = fn (int $standing) => [
        ['id' => (string) $categories[0]->id, 'name' => 'Stehplatz', 'quantity' => (string) $standing, 'price' => '18'],
        ['id' => (string) $categories[1]->id, 'name' => 'Sitzplatz', 'quantity' => '1', 'price' => '42'],
    ];
    $payload = fn (array $overrides) => tripPayload([
        'bus_seats' => '6',
        'advance_booking_from' => '',
        'booking_from' => now()->subDay()->format('Y-m-d\TH:i'),
        'members_only_until' => '',
        'categories' => $rows(3),
        ...$overrides,
    ]);

    actingWithTwoFactor($this->admin)->put($url, $payload(['categories' => $rows(1)]))->assertSessionHasErrors('categories');
    actingWithTwoFactor($this->admin)->put($url, $payload(['categories' => [$rows(3)[0]]]))->assertSessionHasErrors('categories');
    actingWithTwoFactor($this->admin)->put($url, $payload(['status' => 'draft']))->assertSessionHasErrors('status');
    actingWithTwoFactor($this->admin)->put($url, $payload(['allocation_mode' => 'request']))->assertSessionHasErrors('allocation_mode');
    actingWithTwoFactor($this->admin)->put($url, $payload(['categories' => $rows(2)]))->assertSessionHasNoErrors();

    expect($categories[0]->fresh()->quantity)->toBe(2);
});
