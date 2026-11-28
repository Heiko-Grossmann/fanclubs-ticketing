<?php

use App\Enums\AdvanceAccess;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Tenancy\CurrentFanclub;
use App\Tenancy\MissingFanclubContext;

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

it('does not serve requested or suspended fanclubs', function () {
    $requested = Fanclub::factory()->requested()->create();
    $suspended = Fanclub::factory()->suspended()->create();

    $this->get("/{$requested->slug}")->assertNotFound();
    $this->get("/{$suspended->slug}/anmelden")->assertNotFound();
    $this->get('/gibt-es-nicht')->assertNotFound();
});
