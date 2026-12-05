<?php

use App\Enums\MembershipRole;
use App\Enums\OrderItemStatus;
use App\Mail\PaymentReceivedMail;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\Order;
use App\Models\PaymentRequest;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create([
        'settings' => ['bank' => ['holder' => 'Fanclub Nordtribüne e.V.', 'iban' => 'DE89370400440532013000', 'bic' => 'COBADEFFXXX']],
    ]);
    $this->admin = fanclubAdmin($this->fanclub);
    $this->member = member($this->fanclub);
    $this->treasurer = User::factory()->withTwoFactor()->create();
    Membership::factory()->for($this->fanclub)->for($this->treasurer)->treasurer()->create();

    $this->trip = Trip::factory()->for($this->fanclub)->inMemberPhase()
        ->withCategories([['Stehplatz', 5, 1800], ['Sitzplatz', 2, 4200]])
        ->create(['bus_seats' => 10, 'bus_price_cents' => 2500, 'match_date' => today()->addDays(20)]);
    $this->kasse = "/{$this->fanclub->slug}/kasse";
});

/** Member books, admin validates and sends the payment request. */
function orderWithPaymentRequest($test, array $tickets = [['Stehplatz']]): Order
{
    $test->actingAs($test->member)->post(bookingUrl($test->trip), bookingPayload($test->trip, $tickets))->assertSessionHasNoErrors();
    $order = Order::acrossFanclubs()->where('user_id', $test->member->id)->sole();
    requestPayment($test, $order);

    return $order;
}

function requestPayment($test, Order $order): void
{
    $url = "/{$test->fanclub->slug}/admin/fahrten/{$test->trip->id}/bestellungen/aktion";
    actingWithTwoFactor($test->admin)->post($url, ['action' => 'validate', 'orders' => [$order->id]])->assertSessionHasNoErrors();
    actingWithTwoFactor($test->admin)->post($url, ['action' => 'request_payment', 'orders' => [$order->id], 'due_on' => today()->addDays(5)->toDateString()])
        ->assertSessionHasNoErrors();
}

it('lets the treasurer see payment requests and the bank details read-only, with 2FA', function () {
    $order = orderWithPaymentRequest($this);

    // 2FA required like for admins
    $this->actingAs($this->treasurer)->get($this->kasse)->assertRedirect('/zwei-faktor/bestaetigen');

    actingWithTwoFactor($this->treasurer)->get($this->kasse)
        ->assertOk()->assertSee('DE89 3704 0044 0532 0130 00')->assertSee('1 von 1 offen');
    actingWithTwoFactor($this->treasurer)->get("{$this->kasse}/fahrten/{$this->trip->id}")
        ->assertOk()->assertSee($order->number)->assertSee('Zahlungseingang für');

    // treasurer without the admin role stays out of the admin area
    actingWithTwoFactor($this->treasurer)->get("/{$this->fanclub->slug}/admin")->assertForbidden();
});

it('keeps admins without the treasurer flag, members and support sessions out of the cash desk', function () {
    $order = orderWithPaymentRequest($this);
    $payment = PaymentRequest::acrossFanclubs()->sole();

    foreach ([$this->admin, $this->member] as $user) {
        actingWithTwoFactor($user)->get($this->kasse)->assertForbidden();
        actingWithTwoFactor($user)->post("{$this->kasse}/zahlungen/{$payment->id}")->assertForbidden();
    }

    // bulk action in the admin overview: hidden and refused
    $ordersUrl = "/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}/bestellungen";
    actingWithTwoFactor($this->admin)->get($ordersUrl)->assertOk()->assertDontSee('value="mark_paid"', false);
    actingWithTwoFactor($this->admin)->post("{$ordersUrl}/aktion", ['action' => 'mark_paid', 'orders' => [$order->id]])->assertForbidden();

    // platform support in a support session
    $supporter = User::factory()->platformSupport()->withTwoFactor()->create();
    actingWithTwoFactor($supporter)->post('/plattform/support/sitzungen', ['fanclub_id' => $this->fanclub->id, 'reason' => 'Frage zur Zahlung'])
        ->assertSessionHasNoErrors();
    actingWithTwoFactor($supporter)->post("{$ordersUrl}/aktion", ['action' => 'mark_paid', 'orders' => [$order->id]])->assertForbidden();
    actingWithTwoFactor($supporter)->post("{$this->kasse}/zahlungen/{$payment->id}")->assertForbidden();

    expect(PaymentRequest::acrossFanclubs()->find($payment->id)->isPaid())->toBeFalse();
});

it('marks paid per payment request and shows the order as partly paid', function () {
    $order = orderWithPaymentRequest($this);
    // follow-up booking gets its own request -2
    $this->actingAs($this->member)->post(bookingUrl($this->trip), bookingPayload($this->trip, [['Sitzplatz']]))->assertSessionHasNoErrors();
    requestPayment($this, $order);

    [$first, $second] = PaymentRequest::acrossFanclubs()->orderBy('id')->get()->all();
    expect($second->reference)->toBe("{$order->number}-2");

    actingWithTwoFactor($this->treasurer)->post("{$this->kasse}/zahlungen/{$second->id}")->assertSessionHasNoErrors();

    expect($second->fresh()->isPaid())->toBeTrue()
        ->and($first->fresh()->isPaid())->toBeFalse()
        ->and($second->items()->pluck('status')->all())->each->toBe(OrderItemStatus::Paid)
        ->and($first->items()->pluck('status')->all())->each->toBe(OrderItemStatus::PaymentPending)
        ->and($order->fresh('paymentRequests')->paymentState())->toBe('partial');

    Mail::assertQueued(PaymentReceivedMail::class, fn ($m) => $m->hasTo($this->member->email)
        && $m->orderNumber === "{$order->number}-2" && $m->amount === '67,00 €');

    $log = AuditLog::where('action', 'order.paid')->sole();
    expect($log->user_id)->toBe($this->treasurer->id)->and($log->data['reference'])->toBe("{$order->number}-2");

    // marking twice is refused
    actingWithTwoFactor($this->treasurer)->post("{$this->kasse}/zahlungen/{$second->id}")->assertSessionHasErrors('payment');
});

it('lets the treasurer take a payment back until the tickets are assigned', function () {
    $order = orderWithPaymentRequest($this);
    $payment = PaymentRequest::acrossFanclubs()->sole();
    actingWithTwoFactor($this->treasurer)->post("{$this->kasse}/zahlungen/{$payment->id}")->assertSessionHasNoErrors();

    actingWithTwoFactor($this->treasurer)->delete("{$this->kasse}/zahlungen/{$payment->id}")->assertSessionHasNoErrors();
    expect($payment->fresh()->isPaid())->toBeFalse()
        ->and($payment->items()->pluck('status')->all())->each->toBe(OrderItemStatus::PaymentPending)
        ->and(AuditLog::where('action', 'order.payment_reverted')->exists())->toBeTrue();

    // paid again, then assigned by the admin: no way back
    actingWithTwoFactor($this->treasurer)->post("{$this->kasse}/zahlungen/{$payment->id}")->assertSessionHasNoErrors();
    actingWithTwoFactor($this->admin)->post("/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}/bestellungen/aktion",
        ['action' => 'mark_assigned', 'orders' => [$order->id]])->assertSessionHasNoErrors();

    actingWithTwoFactor($this->treasurer)->delete("{$this->kasse}/zahlungen/{$payment->id}")->assertSessionHasErrors('payment');
    expect($payment->fresh()->isPaid())->toBeTrue();
});

it('lets an admin who is also treasurer use the bulk action and the euro toggle', function () {
    Membership::query()->withoutGlobalScopes()->where('user_id', $this->admin->id)->update(['is_treasurer' => true]);
    $order = orderWithPaymentRequest($this);
    $ordersUrl = "/{$this->fanclub->slug}/admin/fahrten/{$this->trip->id}/bestellungen";

    actingWithTwoFactor($this->admin)->get($ordersUrl)->assertOk()->assertSee('value="mark_paid"', false)->assertSee('Zahlungseingang für');
    actingWithTwoFactor($this->admin)->post("{$ordersUrl}/aktion", ['action' => 'mark_paid', 'orders' => [$order->id]])->assertSessionHasNoErrors();

    expect(PaymentRequest::acrossFanclubs()->sole()->isPaid())->toBeTrue();
});

it('does not resolve payment requests of another fanclub', function () {
    // created before any request leaves a fanclub context behind
    $other = Fanclub::factory()->create();
    $foreignTreasurer = User::factory()->withTwoFactor()->create();
    Membership::factory()->for($other)->for($foreignTreasurer)->treasurer()->create();

    orderWithPaymentRequest($this);
    $payment = PaymentRequest::acrossFanclubs()->sole();

    actingWithTwoFactor($foreignTreasurer)->post("/{$other->slug}/kasse/zahlungen/{$payment->id}")->assertNotFound();
    actingWithTwoFactor($foreignTreasurer)->get("/{$other->slug}/kasse/fahrten/{$this->trip->id}")->assertNotFound();
    expect(PaymentRequest::acrossFanclubs()->find($payment->id)->isPaid())->toBeFalse();
});

it('sets admin and treasurer as checkboxes; an admin may make themselves treasurer but not change their own admin role', function () {
    $url = fn (User $u) => "/{$this->fanclub->slug}/admin/mitglieder/".Membership::query()->withoutGlobalScopes()->where('user_id', $u->id)->value('id');

    actingWithTwoFactor($this->admin)->patch($url($this->member), ['is_admin' => '0', 'is_treasurer' => '1'])->assertSessionHasNoErrors();
    $m = Membership::query()->withoutGlobalScopes()->where('user_id', $this->member->id)->sole();
    expect($m->is_treasurer)->toBeTrue()->and($m->role)->toBe(MembershipRole::Member);
    expect(AuditLog::where('action', 'membership.updated')->latest('id')->first()->data)
        ->toMatchArray(['is_treasurer' => ['from' => false, 'to' => true]]);

    // own treasurer flag: allowed; own admin role: refused
    actingWithTwoFactor($this->admin)->patch($url($this->admin), ['is_treasurer' => '1'])->assertSessionHasNoErrors();
    actingWithTwoFactor($this->admin)->patch($url($this->admin), ['is_admin' => '0'])->assertSessionHasErrors('membership');

    $own = Membership::query()->withoutGlobalScopes()->where('user_id', $this->admin->id)->sole();
    expect($own->is_treasurer)->toBeTrue()->and($own->role)->toBe(MembershipRole::Admin);

    actingWithTwoFactor($this->admin)->get("/{$this->fanclub->slug}/admin/mitglieder")
        ->assertOk()->assertSee('name="is_treasurer"', false)->assertDontSee('<select name="role"', false);
});
