<?php

use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentRequest;
use App\Models\Trip;
use App\Tenancy\CurrentFanclub;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->member = member($this->fanclub);
    $this->admin = fanclubAdmin($this->fanclub);
});

function bookedTrip($test, int $matchInDays): Trip
{
    $trip = Trip::factory()->for($test->fanclub)->inMemberPhase()
        ->withCategories([['Stehplatz', 5, 1800]])
        ->create(['bus_seats' => 10, 'match_date' => today()->addDays(30)]);

    $test->actingAs($test->member)->post(bookingUrl($trip), bookingPayload($trip, [['Stehplatz', 'Anna', 'Berg']], [['Bea', 'Bus']]))
        ->assertSessionHasNoErrors();

    $item = OrderItem::acrossFanclubs()->where('trip_id', $trip->id)->where('type', 'ticket')->first();
    $test->actingAs($test->member)->patch('/'.$test->fanclub->slug."/fahrten/{$trip->id}/positionen/{$item->id}/email", ['email' => 'neu@example.test'])
        ->assertSessionHasNoErrors();

    $trip->forceFill(['match_date' => today()->addDays($matchInDays)])->saveQuietly();

    return $trip;
}

it('anonymizes ticket data three months after the match and keeps numbers and amounts', function () {
    $old = bookedTrip($this, -95);
    $recent = bookedTrip($this, -10);
    $order = Order::acrossFanclubs()->where('trip_id', $old->id)->sole();
    app(CurrentFanclub::class)->runAs($this->fanclub, fn () => PaymentRequest::create([
        'order_id' => $order->id, 'reference' => $order->number, 'amount_cents' => 6800, 'due_on' => today(), 'sent_at' => now(),
    ]));

    $this->artisan('app:apply-retention')->assertSuccessful();

    $order->refresh();
    $items = OrderItem::acrossFanclubs()->where('trip_id', $old->id)->get();
    expect($old->fresh()->anonymized_at)->not->toBeNull()
        ->and($order->user_id)->toBeNull()
        ->and($order->contact_phone)->toBeNull()
        ->and($order->number)->not->toBe('')
        ->and($items->pluck('first_name')->unique()->all())->toBe(['Anonymisiert'])
        ->and($items->pluck('email')->filter()->all())->toBe([])
        ->and($items->sum('price_cents'))->toBeGreaterThan(0)
        ->and(PaymentRequest::acrossFanclubs()->sole()->amount_cents)->toBe(6800);

    $emailLog = AuditLog::where('action', 'order_item.email_changed')->get();
    $oldItemIds = $items->pluck('id')->all();
    $anonymizedLog = $emailLog->first(fn ($l) => in_array($l->subject_id, $oldItemIds));
    expect($anonymizedLog->data)->toBeNull()
        ->and($anonymizedLog->user_id)->toBeNull();

    // the recent trip is untouched
    expect($recent->fresh()->anonymized_at)->toBeNull()
        ->and(OrderItem::acrossFanclubs()->where('trip_id', $recent->id)->pluck('first_name')->all())->toContain('Anna')
        ->and(AuditLog::where('action', 'trip.anonymized')->count())->toBe(1);

    // idempotent
    $this->artisan('app:apply-retention')->assertSuccessful();
    expect(AuditLog::where('action', 'trip.anonymized')->count())->toBe(1);
});

it('uses the anonymization period of the fanclub', function () {
    $this->fanclub->update(['settings' => ['anonymize_after_months' => 1]]);
    $trip = bookedTrip($this, -40);

    $this->artisan('app:apply-retention')->assertSuccessful();

    expect($trip->fresh()->anonymized_at)->not->toBeNull();
});

it('removes personal details from the change log after 90 days and entries after one year', function () {
    $personal = AuditLog::create(['fanclub_id' => $this->fanclub->id, 'action' => 'member_list.added', 'data' => ['name' => 'Anna Berg']]);
    $trip = AuditLog::create(['fanclub_id' => $this->fanclub->id, 'action' => 'trip.updated', 'data' => ['x' => 1]]);
    $platform = collect(['settings.updated', 'fanclub.created', 'fanclub.updated', 'two_factor.reset'])
        ->map(fn ($action) => AuditLog::create(['fanclub_id' => $this->fanclub->id, 'action' => $action, 'data' => ['email' => 'b@example.test']]));
    $fresh = AuditLog::create(['fanclub_id' => $this->fanclub->id, 'action' => 'fanclub_admin.added', 'data' => ['email' => 'a@example.test']]);
    $ancient = AuditLog::create(['fanclub_id' => $this->fanclub->id, 'action' => 'trip.created']);
    AuditLog::whereKey([$personal->id, $trip->id, ...$platform->pluck('id')])->update(['created_at' => now()->subDays(91)]);
    AuditLog::whereKey($ancient->id)->update(['created_at' => now()->subDays(366)]);

    $this->artisan('app:apply-retention')->assertSuccessful();
    $this->artisan('model:prune', ['--model' => [AuditLog::class]])->assertSuccessful();

    expect($personal->fresh()->data)->toBeNull()
        ->and($trip->fresh()->data)->toBe(['x' => 1])
        ->and($platform->map(fn ($log) => $log->fresh()->data)->filter()->all())->toBe([])
        ->and($fresh->fresh()->data)->toBe(['email' => 'a@example.test'])
        ->and(AuditLog::find($ancient->id))->toBeNull();
});

it('schedules the deletion jobs', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('model:prune')
        ->expectsOutputToContain('app:apply-retention')
        ->expectsOutputToContain('queue:prune-failed')
        ->assertSuccessful();
});

it('shows imprint and privacy policy, linked in the footer', function () {
    $this->get('/impressum')->assertOk()->assertSee('CUADRUM GmbH')->assertSee('§ 5 DDG')->assertSee('HRB 5396');
    $this->get('/datenschutz')->assertOk()->assertSee('Datenschutzerklärung')->assertSee('Entwurf')->assertDontSee('Verantwortlich für');
    $this->get('/')->assertSee('href="'.url('/impressum').'"', false)->assertSee('href="'.url('/datenschutz').'"', false);
});

it('names the mailbox provider and possible transfers outside the EU', function () {
    $this->get('/datenschutz')->assertOk()
        ->assertSee(config('legal.mailbox_provider'))
        ->assertSee('Data Privacy Framework')
        ->assertDontSee('außerhalb der EU findet nicht statt');
});

it('names the fallback mail provider only when it is configured', function () {
    config(['legal.mail_provider' => 'Scaleway', 'legal.mail_fallback_provider' => null]);
    $this->get('/datenschutz')->assertOk()->assertSee('Scaleway, als Auftragsverarbeiter')->assertDontSee('Ersatzweg')->assertDontSee('ersatzweise');

    config(['legal.mail_fallback_provider' => 'Amazon SES (Frankfurt)']);
    $this->get('/datenschutz')->assertOk()
        ->assertSee('Scaleway; bei einer Störung ersatzweise Amazon SES (Frankfurt), als Auftragsverarbeiter')
        ->assertSee('US-Konzern Amazon')->assertSee('Sperrliste');
});

it('shows the fanclub as controller on its privacy page', function () {
    $this->get("/{$this->fanclub->slug}/datenschutz")->assertOk()->assertSee('noch nicht hinterlegt');

    actingWithTwoFactor($this->admin)->put("/{$this->fanclub->slug}/admin/einstellungen", [
        'categories' => [['name' => 'Stehplatz']],
        'legal_name' => 'Fanclub Nordkurve e.V.',
        'legal_address' => "Hauptstr. 1\n12345 Musterstadt",
        'legal_email' => 'vorstand@example.test',
        'anonymize_after_months' => 6,
    ])->assertSessionHasNoErrors();

    $this->get("/{$this->fanclub->slug}/datenschutz")
        ->assertSee('Fanclub Nordkurve e.V.')->assertSee('Hauptstr. 1<br />', false)->assertSee('vorstand@example.test')
        ->assertSee('6 Monate nach dem Spiel');

    $this->get("/{$this->fanclub->slug}")->assertSee('href="'.url("/{$this->fanclub->slug}/datenschutz").'"', false);
});

it('requires address and e-mail with the controller name', function () {
    actingWithTwoFactor($this->admin)->put("/{$this->fanclub->slug}/admin/einstellungen", [
        'categories' => [['name' => 'Stehplatz']],
        'legal_name' => 'Fanclub Nordkurve e.V.',
    ])->assertSessionHasErrors(['legal_address', 'legal_email']);
});
