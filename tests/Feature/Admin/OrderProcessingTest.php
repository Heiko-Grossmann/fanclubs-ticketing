<?php

use App\Enums\OrderItemStatus;
use App\Enums\OrderReviewStatus;
use App\Mail\OrderMessageMail;
use App\Mail\PaymentReceivedMail;
use App\Mail\PaymentRequestMail;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\MemberListEntry;
use App\Models\Order;
use App\Models\PaymentRequest;
use App\Models\Trip;
use App\Tenancy\CurrentFanclub;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create([
        'settings' => ['bank' => ['holder' => 'Fanclub Nordtribüne e.V.', 'iban' => 'DE89370400440532013000', 'bic' => 'COBADEFFXXX']],
    ]);
    $this->member = member($this->fanclub);
    $this->admin = fanclubAdmin($this->fanclub, treasurer: true);
    $this->trip = Trip::factory()->for($this->fanclub)->inMemberPhase()
        ->withCategories([['Stehplatz', 5, 1800], ['Sitzplatz', 2, 4200]])
        ->create(['bus_seats' => 10, 'bus_price_cents' => 2500, 'match_date' => today()->addDays(20)]);
    $this->ordersUrl = "/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}/bestellungen";
    $this->bulkUrl = "{$this->ordersUrl}/aktion";
});

function placeOrder($test, array $tickets = [['Stehplatz']], $user = null, array $bus = []): Order
{
    $user ??= $test->member;
    $test->actingAs($user)->post(bookingUrl($test->trip), bookingPayload($test->trip, $tickets, $bus))->assertSessionHasNoErrors();

    return Order::acrossFanclubs()->where('user_id', $user->id)->where('trip_id', $test->trip->id)->with('items')->sole();
}

function bulk($test, string $action, array $orders, array $extra = [])
{
    return actingWithTwoFactor($test->admin)->post($test->bulkUrl, ['action' => $action, 'orders' => array_map(fn ($o) => $o->id, $orders), ...$extra]);
}

function statusesOf(Order $order): array
{
    return $order->fresh('items')->items->map(fn ($i) => $i->status)->all();
}

it('runs the full flow: valid, payment request with GiroCode, paid, assigned', function () {
    $order = placeOrder($this, [['Stehplatz'], ['Sitzplatz']], bus: [['Bea', 'Bus']]);

    bulk($this, 'validate', [$order])->assertSessionHasNoErrors();
    expect($order->fresh()->review_status)->toBe(OrderReviewStatus::Valid)
        ->and($order->fresh()->reviewed_by)->toBe($this->admin->id);

    $due = today()->addDays(10)->toDateString();
    bulk($this, 'request_payment', [$order], ['due_on' => $due])->assertSessionHasNoErrors();

    $request = PaymentRequest::acrossFanclubs()->sole();
    expect($request->reference)->toBe($order->number)
        ->and($request->amount_cents)->toBe(4300 + 6700 + 2500)
        ->and($request->due_on->toDateString())->toBe($due)
        ->and(statusesOf($order))->each->toBe(OrderItemStatus::PaymentPending);

    Mail::assertQueued(PaymentRequestMail::class, function (PaymentRequestMail $mail) use ($order) {
        $html = $mail->render();

        return $mail->hasTo($this->member->email)
            && $mail->reference === $order->number
            && str_contains($html, 'DE89 3704 0044 0532 0130 00')
            && str_contains($html, '135,00')
            && str_contains($html, 'data:image/png;base64,');
    });

    // member sees the transfer details and the GiroCode
    $this->actingAs($this->member)->get("/{$this->fanclub->slug}/fahrten/{$this->trip->id}")
        ->assertSee('Bitte überweisen bis')->assertSee($order->number)->assertSee('<svg', false);

    bulk($this, 'mark_paid', [$order])->assertSessionHasNoErrors();
    expect(statusesOf($order))->each->toBe(OrderItemStatus::Paid)
        ->and($request->fresh()->paid_at)->not->toBeNull();
    Mail::assertQueued(PaymentReceivedMail::class, fn ($m) => $m->hasTo($this->member->email) && $m->amount === '135,00 €');

    bulk($this, 'mark_assigned', [$order])->assertSessionHasNoErrors();
    expect(statusesOf($order))->each->toBe(OrderItemStatus::Assigned);

    expect(AuditLog::pluck('action')->all())->toContain('order.validated', 'order.payment_requested', 'order.paid', 'order.assigned');
});

it('sends payment requests only for valid orders and skips the rest', function () {
    $valid = placeOrder($this);
    $pending = placeOrder($this, user: member($this->fanclub));
    bulk($this, 'validate', [$valid]);

    bulk($this, 'request_payment', [$valid, $pending], ['due_on' => today()->addDays(5)->toDateString()])
        ->assertSessionHas('status', fn ($s) => str_contains($s, '1 Bestellung') && str_contains($s, '1 übersprungen') && str_contains($s, 'noch nicht als gültig'));

    expect(PaymentRequest::acrossFanclubs()->count())->toBe(1)
        ->and(statusesOf($pending))->each->toBe(OrderItemStatus::Booked);
    Mail::assertQueuedCount(1 + 2); // two booking confirmations, one payment request
});

it('requires the bank account and a due date up to the match day', function () {
    $order = placeOrder($this);
    bulk($this, 'validate', [$order]);

    bulk($this, 'request_payment', [$order], ['due_on' => $this->trip->match_date->copy()->addDay()->toDateString()])->assertSessionHasErrors('due_on');
    bulk($this, 'request_payment', [$order], ['due_on' => today()->subDay()->toDateString()])->assertSessionHasErrors('due_on');
    bulk($this, 'request_payment', [$order])->assertSessionHasErrors('due_on');

    $this->fanclub->update(['settings' => []]);
    bulk($this, 'request_payment', [$order], ['due_on' => today()->toDateString()])->assertSessionHasErrors('orders');

    expect(PaymentRequest::acrossFanclubs()->count())->toBe(0);
});

it('suggests the due date x days before the match from the settings', function () {
    $this->fanclub->update(['settings' => [...$this->fanclub->settings, 'payment_days_before_match' => 4]]);

    actingWithTwoFactor($this->admin)->get($this->ordersUrl)
        ->assertOk()
        ->assertViewHas('suggestedDueOn', fn ($d) => $d->toDateString() === $this->trip->match_date->copy()->subDays(4)->toDateString());
});

it('gives a follow-up booking its own payment request and resets the review', function () {
    $order = placeOrder($this);
    bulk($this, 'validate', [$order]);
    bulk($this, 'request_payment', [$order], ['due_on' => today()->addDays(5)->toDateString()]);

    placeOrder($this, [['Sitzplatz']]);
    expect($order->fresh()->review_status)->toBe(OrderReviewStatus::Pending);

    bulk($this, 'validate', [$order]);
    bulk($this, 'request_payment', [$order], ['due_on' => today()->addDays(5)->toDateString()]);

    $requests = PaymentRequest::acrossFanclubs()->orderBy('id')->get();
    expect($requests->pluck('reference')->all())->toBe([$order->number, "{$order->number}-2"])
        ->and($requests->pluck('amount_cents')->all())->toBe([4300, 6700]);
});

it('only marks items with an open payment as paid', function () {
    $order = placeOrder($this);

    bulk($this, 'mark_paid', [$order])->assertSessionHas('status', fn ($s) => str_contains($s, 'keine offene Zahlung'));
    expect(statusesOf($order))->each->toBe(OrderItemStatus::Booked);
    Mail::assertNotQueued(PaymentReceivedMail::class);
});

it('confirms requested returns in bulk', function () {
    $order = placeOrder($this, [['Stehplatz'], ['Stehplatz']]);
    $item = $order->items->first();
    $this->actingAs($this->member)->post("/{$this->fanclub->slug}/fahrten/{$this->trip->id}/positionen/{$item->id}/abgeben");

    bulk($this, 'confirm_returns', [$order])->assertSessionHasNoErrors();

    expect($item->fresh()->status)->toBe(OrderItemStatus::Returned)
        ->and($order->items->last()->fresh()->status)->toBe(OrderItemStatus::Booked);
});

it('sends a message to the selected orderers', function () {
    $a = placeOrder($this);
    $other = member($this->fanclub);
    placeOrder($this, user: $other);

    bulk($this, 'message', [$a], ['subject' => 'Abfahrt verschoben', 'body' => "Abfahrt 9 Uhr.\nBis dann!"])->assertSessionHasNoErrors();

    Mail::assertQueued(OrderMessageMail::class, 1);
    Mail::assertQueued(OrderMessageMail::class, fn ($m) => $m->hasTo($this->member->email) && $m->subjectLine === 'Abfahrt verschoben');

    bulk($this, 'message', [$a], ['subject' => "Hallo\nBcc: x@example.test", 'body' => 'x'])->assertSessionHasErrors('subject');
});

it('ignores orders of other trips and other fanclubs in bulk actions', function () {
    $other = Fanclub::factory()->create();
    $otherTrip = Trip::factory()->for($other)->inMemberPhase()->withCategories([['Stehplatz', 5, 1800]])->create();
    $foreign = app(CurrentFanclub::class)->runAs($other, fn () => Order::create([
        'trip_id' => $otherTrip->id, 'user_id' => member($other)->id, 'year' => 2026, 'sequence' => 1, 'number' => '2026-0001', 'consent_at' => now(),
    ]));

    actingWithTwoFactor($this->admin)->post($this->bulkUrl, ['action' => 'validate', 'orders' => [$foreign->id]])
        ->assertSessionHas('status', fn ($s) => str_starts_with($s, '0 Bestellungen'));

    expect(Order::acrossFanclubs()->find($foreign->id)->review_status)->toBe(OrderReviewStatus::Pending);
});

it('shows the member check per ticket and filters problem orders', function () {
    app(CurrentFanclub::class)->runAs($this->fanclub, fn () => MemberListEntry::create(['first_name' => 'Thomas', 'last_name' => 'Müller']));

    $exact = placeOrder($this, [['Stehplatz', 'thomas', 'Mueller']]);
    $similar = placeOrder($this, [['Stehplatz', 'Tomas', 'Müller']], member($this->fanclub));
    $none = placeOrder($this, [['Stehplatz', 'Erika', 'Mustermann']], member($this->fanclub));

    actingWithTwoFactor($this->admin)->get($this->ordersUrl)
        ->assertOk()
        ->assertSee('Treffer')->assertSee('Ähnlich')->assertSee('Kein Treffer')->assertSee('Liste: Thomas Müller');

    actingWithTwoFactor($this->admin)->get("{$this->ordersUrl}?check=problem")
        ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->sort()->values()->all() === collect([$similar->id, $none->id])->sort()->values()->all());
});

it('filters by search, status and review', function () {
    $a = placeOrder($this, [['Stehplatz', 'Zora', 'Zander']]);
    $b = placeOrder($this, user: member($this->fanclub));
    bulk($this, 'validate', [$b]);

    $get = fn (string $q) => actingWithTwoFactor($this->admin)->get("{$this->ordersUrl}?{$q}")->viewData('orders')->pluck('id')->all();

    expect($get('q=zander'))->toBe([$a->id])
        ->and($get('q='.$b->number))->toBe([$b->id])
        ->and($get('review=valid'))->toBe([$b->id])
        ->and($get('review=pending'))->toBe([$a->id])
        ->and($get('status=payment_pending'))->toBe([]);
});

it('shows the change log of the trip', function () {
    $order = placeOrder($this);
    bulk($this, 'validate', [$order]);

    actingWithTwoFactor($this->admin)->get($this->ordersUrl)
        ->assertViewHas('log', fn ($log) => $log->pluck('action')->contains('order.validated'))
        ->assertSee('Als gültig markiert');
});
