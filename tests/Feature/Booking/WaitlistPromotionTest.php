<?php

use App\Actions\PromoteWaitlist;
use App\Enums\AllocationMode;
use App\Enums\OrderItemStatus;
use App\Mail\WaitlistPromotedMail;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Models\TripCategory;
use App\Tenancy\CurrentFanclub;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->admin = fanclubAdmin($this->fanclub);
    $this->trip = Trip::factory()->for($this->fanclub)->inMemberPhase()
        ->withCategories([['Stehplatz', 2, 1800]])
        ->create(['bus_seats' => 6, 'waitlist_enabled' => true]);
});

function bookAs($test, $user, int $tickets, array $overrides = []): Order
{
    $test->actingAs($user)
        ->post(bookingUrl($test->trip), bookingPayload($test->trip, array_fill(0, $tickets, ['Stehplatz']), overrides: $overrides))
        ->assertSessionHasNoErrors();

    return Order::acrossFanclubs()->where('trip_id', $test->trip->id)->where('user_id', $user->id)->with('items')->sole();
}

function statusesFor(Order $order): array
{
    return OrderItem::acrossFanclubs()->where('order_id', $order->id)->orderBy('id')->pluck('status')->all();
}

function returnSeat($test, $user, OrderItem $item): void
{
    $slug = $test->fanclub->slug;
    $test->actingAs($user)->post("/{$slug}/fahrten/{$test->trip->id}/positionen/{$item->id}/abgeben")->assertSessionHasNoErrors();
}

it('moves the oldest waiting ticket up when a return is confirmed, and mails the member', function () {
    [$a, $b, $c] = [member($this->fanclub), member($this->fanclub), member($this->fanclub)];
    $orderA = bookAs($this, $a, 2);
    $orderB = bookAs($this, $b, 1);
    $orderC = bookAs($this, $c, 1);
    expect(statusesFor($orderB))->toBe([OrderItemStatus::Waitlisted])->and(statusesFor($orderC))->toBe([OrderItemStatus::Waitlisted]);

    $item = $orderA->items->first();
    returnSeat($this, $a, $item);
    actingWithTwoFactor($this->admin)
        ->patch("/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}/positionen/{$item->id}", ['action' => 'confirm_return'])
        ->assertSessionHas('status', fn ($s) => str_contains($s, '1 Ticket ist von der Warteliste nachgerückt'));

    expect(statusesFor($orderB))->toBe([OrderItemStatus::Booked])
        ->and(statusesFor($orderC))->toBe([OrderItemStatus::Waitlisted])
        ->and(AuditLog::query()->where('action', 'order.waitlist_promoted')->where('subject_id', $orderB->id)->exists())->toBeTrue();
    Mail::assertQueued(WaitlistPromotedMail::class, fn ($m) => $m->hasTo($b->email) && $m->orderNumber === $orderB->number
        && str_contains($m->render(), 'von der Warteliste nachgerückt'));
    Mail::assertNotQueued(WaitlistPromotedMail::class, fn ($m) => $m->hasTo($c->email));

    // no free seat left: a new booking waits behind C
    $d = member($this->fanclub);
    expect(statusesFor(bookAs($this, $d, 1)))->toBe([OrderItemStatus::Waitlisted]);
});

it('gives a free seat to waiting tickets before a new booking', function () {
    [$a, $b, $newcomer] = [member($this->fanclub), member($this->fanclub), member($this->fanclub)];
    $orderA = bookAs($this, $a, 2);
    $orderB = bookAs($this, $b, 1);
    // seat freed without promotion (e.g. data from before this rule)
    $orderA->items->first()->forceFill(['status' => OrderItemStatus::Returned])->saveQuietly();

    $orderNew = bookAs($this, $newcomer, 1);

    expect(statusesFor($orderB))->toBe([OrderItemStatus::Booked])
        ->and(statusesFor($orderNew))->toBe([OrderItemStatus::Waitlisted]);
});

it('skips a group that does not fit and moves it up only as a whole', function () {
    [$a, $group, $single] = [member($this->fanclub), member($this->fanclub), member($this->fanclub)];
    $orderA = bookAs($this, $a, 2);
    $orderGroup = bookAs($this, $group, 3, ['keep_together' => '1']);
    $orderSingle = bookAs($this, $single, 1);

    foreach ($orderA->items as $item) {
        returnSeat($this, $a, $item);
    }
    actingWithTwoFactor($this->admin)
        ->post("/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}/bestellungen/aktion", ['action' => 'confirm_returns', 'orders' => [$orderA->id]])
        ->assertSessionHas('status', fn ($s) => str_contains($s, '1 Ticket ist von der Warteliste nachgerückt'));

    // 2 seats free: the group of 3 is skipped, the single ticket behind it moves up
    expect(statusesFor($orderGroup))->toBe(array_fill(0, 3, OrderItemStatus::Waitlisted))
        ->and(statusesFor($orderSingle))->toBe([OrderItemStatus::Booked]);

    // more seats: the group moves up completely
    app(CurrentFanclub::class)->runAs($this->fanclub, function () {
        TripCategory::query()->where('trip_id', $this->trip->id)->update(['quantity' => 4]);
        expect(app(PromoteWaitlist::class)->handle($this->trip->fresh()))->toBe(3);
    });
    expect(statusesFor($orderGroup))->toBe(array_fill(0, 3, OrderItemStatus::Booked));
    Mail::assertQueued(WaitlistPromotedMail::class, fn ($m) => $m->hasTo($group->email) && count($m->lines) === 3);
});

it('moves waiting tickets up when the admin enlarges the quota', function () {
    [$a, $b] = [member($this->fanclub), member($this->fanclub)];
    bookAs($this, $a, 2);
    $orderB = bookAs($this, $b, 1);

    $categoryId = TripCategory::acrossFanclubs()->where('trip_id', $this->trip->id)->value('id');
    $payload = tripPayload([
        'opponent' => $this->trip->opponent,
        'match_date' => $this->trip->match_date->toDateString(),
        'allocation' => 'quota_waitlist',
        'categories' => [['id' => $categoryId, 'name' => 'Stehplatz', 'quantity' => 3, 'price' => '18.00']],
    ]);
    actingWithTwoFactor($this->admin)->put("/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}", $payload)->assertSessionHasNoErrors();

    expect(statusesFor($orderB))->toBe([OrderItemStatus::Booked]);
});

it('never promotes automatically without a quota waitlist', function () {
    $this->trip->update(['allocation_mode' => AllocationMode::Request, 'waitlist_enabled' => false]);
    $order = bookAs($this, member($this->fanclub), 1);
    $order->items->first()->forceFill(['status' => OrderItemStatus::Waitlisted])->saveQuietly();

    app(CurrentFanclub::class)->runAs($this->fanclub, fn () => expect(app(PromoteWaitlist::class)->handle($this->trip->fresh()))->toBe(0));
    expect(statusesFor($order))->toBe([OrderItemStatus::Waitlisted]);
});
