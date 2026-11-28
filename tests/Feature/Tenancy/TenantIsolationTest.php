<?php

use App\Enums\AdvanceAccess;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\Order;
use App\Models\OrderItem as OrderItemModel;
use App\Models\Trip;
use App\Models\TripCategory;
use App\Tenancy\CurrentFanclub;
use App\Tenancy\MissingFanclubContext;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->a = Fanclub::factory()->create();
    $this->b = Fanclub::factory()->create();
    $this->context = app(CurrentFanclub::class);
});

it('fails closed when tenant data is queried without fanclub context', function () {
    Membership::factory()->for($this->a)->create();

    expect(fn () => Membership::count())->toThrow(MissingFanclubContext::class)
        ->and(fn () => Membership::query()->get())->toThrow(MissingFanclubContext::class);
});

it('only returns rows of the current fanclub', function () {
    Membership::factory()->for($this->a)->count(2)->create();
    Membership::factory()->for($this->b)->count(3)->create();

    expect($this->context->runAs($this->a, fn () => Membership::count()))->toBe(2)
        ->and($this->context->runAs($this->b, fn () => Membership::count()))->toBe(3)
        ->and(Membership::acrossFanclubs()->count())->toBe(5);
});

it('fills fanclub_id from the context', function () {
    $user = member($this->b);

    $created = $this->context->runAs($this->a, fn () => Membership::create(['user_id' => $user->id]));

    expect($created->fanclub_id)->toBe($this->a->id);
});

it('refuses writes into another fanclub', function () {
    $user = member($this->a);

    expect(fn () => $this->context->runAs($this->a, fn () => Membership::create(['user_id' => $user->id, 'fanclub_id' => $this->b->id])))
        ->toThrow(MissingFanclubContext::class)
        ->and(Membership::acrossFanclubs()->where('fanclub_id', $this->b->id)->count())->toBe(0);
});

it('refuses to create tenant rows without context and without explicit fanclub', function () {
    $user = member($this->a);

    expect(fn () => Membership::create(['user_id' => $user->id]))->toThrow(MissingFanclubContext::class);
});

it('refuses to move a row to another fanclub', function () {
    $membership = Membership::factory()->for($this->a)->create();

    $this->context->runAs($this->a, fn () => $membership->update(['fanclub_id' => $this->b->id]));
})->throws(MissingFanclubContext::class);

it('denies admins of one fanclub access to the admin area of another', function () {
    $admin = fanclubAdmin($this->a);

    actingWithTwoFactor($admin)->get("/{$this->a->slug}/admin")->assertOk();
    actingWithTwoFactor($admin)->get("/{$this->b->slug}/admin")->assertForbidden();
    actingWithTwoFactor($admin)->get("/{$this->b->slug}/admin/mitglieder")->assertForbidden();
});

it('returns 404 when a membership of another fanclub is addressed via own admin area', function () {
    $admin = fanclubAdmin($this->a);
    $foreign = Membership::factory()->for($this->b)->create();

    actingWithTwoFactor($admin)
        ->patch("/{$this->a->slug}/admin/mitglieder/{$foreign->id}", ['advance_access' => 'vip'])
        ->assertNotFound();

    expect(Membership::acrossFanclubs()->find($foreign->id)->advance_access)->toBe(AdvanceAccess::None);
});

it('lists only members of the own fanclub', function () {
    $admin = fanclubAdmin($this->a);
    $own = member($this->a);
    $ownPending = member($this->a, 'pending');
    $foreign = member($this->b);
    $foreignPending = member($this->b, 'pending');

    actingWithTwoFactor($admin)->get("/{$this->a->slug}/admin/mitglieder")
        ->assertOk()
        ->assertSee($own->email)
        ->assertSee($ownPending->email)
        ->assertDontSee($foreign->email)
        ->assertDontSee($foreignPending->email);
});

it('shows a member of fanclub B no access state in fanclub A', function () {
    $user = member($this->b);

    $this->actingAs($user)->get("/{$this->a->slug}")->assertOk()->assertSee('Zugang anfragen');
});

it('fails closed for trips and categories without fanclub context', function () {
    Trip::factory()->for($this->a)->withCategories()->create();

    expect(fn () => Trip::count())->toThrow(MissingFanclubContext::class)
        ->and(fn () => TripCategory::count())->toThrow(MissingFanclubContext::class)
        ->and($this->context->runAs($this->b, fn () => Trip::count()))->toBe(0)
        ->and($this->context->runAs($this->b, fn () => TripCategory::count()))->toBe(0);
});

it('returns 404 when a trip of another fanclub is addressed via own admin area', function () {
    $admin = fanclubAdmin($this->a);
    $foreign = Trip::factory()->for($this->b)->inMemberPhase()->withCategories()->create(['opponent' => 'Fremd FC']);
    $base = "/{$this->a->slug}/admin/fahrten/{$foreign->id}";

    actingWithTwoFactor($admin)->get("{$base}/bearbeiten")->assertNotFound();
    actingWithTwoFactor($admin)->put($base, tripPayload(['opponent' => 'Gekapert']))->assertNotFound();
    actingWithTwoFactor($admin)->post("{$base}/nichtmitglieder")->assertNotFound();
    actingWithTwoFactor($admin)->delete($base)->assertNotFound();

    $foreign = Trip::acrossFanclubs()->find($foreign->id);
    expect($foreign->opponent)->toBe('Fremd FC')
        ->and($foreign->opened_for_non_members_at)->toBeNull();
});

it('lists only trips of the own fanclub', function () {
    $admin = fanclubAdmin($this->a);
    $member = member($this->a);
    Trip::factory()->for($this->a)->create(['opponent' => 'Eigener FC']);
    Trip::factory()->for($this->b)->create(['opponent' => 'Fremder FC']);

    actingWithTwoFactor($admin)->get("/{$this->a->slug}/admin/fahrten")->assertSee('Eigener FC')->assertDontSee('Fremder FC');
    $this->actingAs($member)->get("/{$this->a->slug}")->assertSee('Eigener FC')->assertDontSee('Fremder FC');
});

it('does not show trips of another fanclub to members', function () {
    $member = member($this->a);
    $foreign = Trip::factory()->for($this->b)->create();

    $this->actingAs($member)->get("/{$this->a->slug}/fahrten/{$foreign->id}")->assertNotFound();
    $this->actingAs($member)->get("/{$this->b->slug}/fahrten/{$foreign->id}")->assertRedirect("/{$this->b->slug}");
});

it('does not touch categories of other trips when their id is submitted', function () {
    $admin = fanclubAdmin($this->a);
    $own = Trip::factory()->for($this->a)->withCategories()->create();
    $foreign = Trip::factory()->for($this->b)->withCategories()->create();
    $foreignCategory = TripCategory::acrossFanclubs()->where('trip_id', $foreign->id)->first();

    actingWithTwoFactor($admin)
        ->put("/{$this->a->slug}/admin/fahrten/{$own->id}", tripPayload(['categories' => [
            ['id' => (string) $foreignCategory->id, 'name' => 'Übernommen', 'quantity' => '5', 'price' => '1'],
        ]]))
        ->assertSessionHasNoErrors();

    expect(TripCategory::acrossFanclubs()->find($foreignCategory->id)->name)->toBe($foreignCategory->name)
        ->and(TripCategory::acrossFanclubs()->where('trip_id', $own->id)->pluck('name')->all())->toBe(['Übernommen'])
        ->and(TripCategory::acrossFanclubs()->where('trip_id', $own->id)->value('fanclub_id'))->toBe($this->a->id);
});

it('keeps orders, items and order numbers separate per fanclub', function () {
    Mail::fake();
    $tripA = Trip::factory()->for($this->a)->inMemberPhase()->withCategories()->create();
    $tripB = Trip::factory()->for($this->b)->inMemberPhase()->withCategories()->create();
    $memberA = member($this->a);
    $memberB = member($this->b);

    $this->actingAs($memberA)->post(bookingUrl($tripA), bookingPayload($tripA))->assertSessionHasNoErrors();
    $this->actingAs($memberB)->post(bookingUrl($tripB), bookingPayload($tripB))->assertSessionHasNoErrors();

    $itemB = itemsOf($tripB)->sole();
    $this->context->set(null); // the test app keeps the context of the last request

    expect(Order::acrossFanclubs()->pluck('number')->unique()->all())->toBe([now()->year.'-0001'])
        ->and($itemB->fanclub_id)->toBe($this->b->id)
        ->and(fn () => OrderItemModel::count())->toThrow(MissingFanclubContext::class)
        ->and($this->context->runAs($this->a, fn () => OrderItemModel::count()))->toBe(1);

    // member of A cannot book trips of B through A's address, nor touch B's items
    $this->actingAs($memberA)->post("/{$this->a->slug}/fahrten/{$tripB->id}/buchen", bookingPayload($tripB))->assertNotFound();
    $this->actingAs($memberA)->post("/{$this->a->slug}/fahrten/{$tripA->id}/positionen/{$itemB->id}/abgeben")->assertNotFound();

    // admin of A cannot see or change B's orders
    $adminA = fanclubAdmin($this->a);
    actingWithTwoFactor($adminA)->get("/{$this->a->slug}/admin/fahrten/{$tripB->id}/bestellungen")->assertNotFound();
    actingWithTwoFactor($adminA)->patch("/{$this->a->slug}/admin/fahrten/{$tripA->id}/positionen/{$itemB->id}", ['action' => 'reject'])->assertNotFound();
    actingWithTwoFactor($adminA)->get("/{$this->a->slug}/admin/fahrten/{$tripA->id}/bestellungen")->assertDontSee($memberB->email);

    expect(OrderItemModel::acrossFanclubs()->find($itemB->id)->status->value)->toBe('booked');
});

it('does not serve requested or suspended fanclubs', function () {
    $requested = Fanclub::factory()->requested()->create();
    $suspended = Fanclub::factory()->suspended()->create();

    $this->get("/{$requested->slug}")->assertNotFound();
    $this->get("/{$suspended->slug}/anmelden")->assertNotFound();
    $this->get('/gibt-es-nicht')->assertNotFound();
});
