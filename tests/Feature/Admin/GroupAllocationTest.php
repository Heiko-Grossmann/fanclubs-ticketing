<?php

use App\Enums\OrderItemStatus;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Models\TripCategory;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->admin = fanclubAdmin($this->fanclub);
    $this->trip = Trip::factory()->for($this->fanclub)->inMemberPhase()
        ->withCategories([['Stehplatz', 2, 1800]])
        ->create(['bus_seats' => 10, 'waitlist_enabled' => true]);
    $this->itemUrl = fn (OrderItem $item) => "/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}/positionen/{$item->id}";

    // Quota full, then a family of three waits "only together".
    groupBook($this, member($this->fanclub), 2);
    $this->family = groupBook($this, member($this->fanclub), 3, ['keep_together' => '1']);
});

function groupBook($test, $user, int $tickets, array $overrides = []): Order
{
    $test->actingAs($user)
        ->post(bookingUrl($test->trip), bookingPayload($test->trip, array_fill(0, $tickets, ['Stehplatz']), overrides: $overrides))
        ->assertSessionHasNoErrors();

    return Order::acrossFanclubs()->where('trip_id', $test->trip->id)->where('user_id', $user->id)->with('items')->sole();
}

function groupStatuses(Order $order): array
{
    return OrderItem::acrossFanclubs()->where('order_id', $order->id)->orderBy('id')->pluck('status')->all();
}

/** More seats without running the automatic promotion (as if the admin raised the quota elsewhere). */
function setQuota($test, int $quantity): void
{
    TripCategory::acrossFanclubs()->where('trip_id', $test->trip->id)->update(['quantity' => $quantity]);
}

it('allocates a waiting group only as a whole', function () {
    $first = $this->family->items->first();
    expect(groupStatuses($this->family))->toBe(array_fill(0, 3, OrderItemStatus::Waitlisted))
        ->and($first->waitlist_group)->not->toBeNull();

    setQuota($this, 4); // 2 free, the group needs 3
    actingWithTwoFactor($this->admin)->patch(($this->itemUrl)($first), ['action' => 'allocate'])
        ->assertSessionHasErrors(['item' => 'Die Gruppe (3 Tickets, nur zusammen) passt nicht: Stehplatz hat nur 2 frei. Sag die Gruppe ab oder löse sie nach Rücksprache mit dem Besteller auf.']);
    expect(groupStatuses($this->family))->toBe(array_fill(0, 3, OrderItemStatus::Waitlisted));

    setQuota($this, 5);
    actingWithTwoFactor($this->admin)->patch(($this->itemUrl)($first), ['action' => 'allocate'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'Gruppe zugeteilt (3 Tickets)'));

    expect(groupStatuses($this->family))->toBe(array_fill(0, 3, OrderItemStatus::Booked))
        ->and(AuditLog::where('action', 'order_item.allocate')->count())->toBe(3);
});

it('lets the admin dissolve a group and allocate single tickets, without touching other groups', function () {
    $other = groupBook($this, member($this->fanclub), 2, ['keep_together' => '1']);
    $otherGroup = $other->items->first()->waitlist_group;
    $first = $this->family->items->first();

    actingWithTwoFactor($this->admin)->get("/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}/bestellungen")
        ->assertOk()->assertSee('Gruppe nachrücken (3)')->assertSee('Gruppe auflösen');

    actingWithTwoFactor($this->admin)->patch(($this->itemUrl)($first), ['action' => 'dissolve_group'])
        ->assertSessionHasNoErrors();

    expect(OrderItem::acrossFanclubs()->where('order_id', $this->family->id)->whereNotNull('waitlist_group')->count())->toBe(0)
        ->and(OrderItem::acrossFanclubs()->where('order_id', $other->id)->pluck('waitlist_group')->unique()->all())->toBe([$otherGroup])
        ->and(AuditLog::where('action', 'order_item.group_dissolved')->sole()->data['items'])->toBe(3);

    setQuota($this, 3);
    actingWithTwoFactor($this->admin)->patch(($this->itemUrl)($first), ['action' => 'allocate'])->assertSessionHasNoErrors();
    expect(groupStatuses($this->family))->toBe([OrderItemStatus::Booked, OrderItemStatus::Waitlisted, OrderItemStatus::Waitlisted]);

    // nothing to dissolve any more
    actingWithTwoFactor($this->admin)->patch(($this->itemUrl)($this->family->items->last()), ['action' => 'dissolve_group'])
        ->assertSessionHasErrors('item');
});
