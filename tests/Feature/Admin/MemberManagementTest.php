<?php

use App\Enums\AdvanceAccess;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Mail\MembershipApprovedMail;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Membership;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->admin = fanclubAdmin($this->fanclub);
    $this->url = fn (Membership $m) => "/{$this->fanclub->slug}/admin/mitglieder/{$m->id}";
});

function membershipOf($user): Membership
{
    return Membership::acrossFanclubs()->where('user_id', $user->id)->sole();
}

it('approves a pending registration, logs it and informs the member', function () {
    $user = member($this->fanclub, 'pending');
    $membership = membershipOf($user);

    actingWithTwoFactor($this->admin)
        ->patch(($this->url)($membership), ['status' => 'active'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $membership->refresh();
    expect($membership->status)->toBe(MembershipStatus::Active)
        ->and($membership->approved_by)->toBe($this->admin->id)
        ->and($membership->approved_at)->not->toBeNull();

    $log = AuditLog::sole();
    expect($log->action)->toBe('membership.approved')
        ->and($log->fanclub_id)->toBe($this->fanclub->id)
        ->and($log->user_id)->toBe($this->admin->id)
        ->and($log->data['status'])->toBe(['from' => 'pending', 'to' => 'active']);

    Mail::assertQueued(MembershipApprovedMail::class, fn ($mail) => $mail->hasTo($user->email));
});

it('rejects a pending registration', function () {
    $membership = membershipOf(member($this->fanclub, 'pending'));

    actingWithTwoFactor($this->admin)->patch(($this->url)($membership), ['status' => 'rejected']);

    $membership->refresh();
    expect($membership->status)->toBe(MembershipStatus::Rejected)
        ->and($membership->rejected_at)->not->toBeNull();
    Mail::assertNothingQueued();
});

it('sets role and early booking entitlement', function () {
    $membership = membershipOf(member($this->fanclub));

    actingWithTwoFactor($this->admin)
        ->patch(($this->url)($membership), ['role' => 'admin', 'advance_access' => 'board'])
        ->assertSessionHasNoErrors();

    $membership->refresh();
    expect($membership->role)->toBe(MembershipRole::Admin)
        ->and($membership->advance_access)->toBe(AdvanceAccess::Board);

    expect(AuditLog::sole()->data)->toBe([
        'role' => ['from' => 'member', 'to' => 'admin'],
        'advance_access' => ['from' => 'none', 'to' => 'board'],
    ]);
});

it('does not let admins change their own role or status', function () {
    $own = membershipOf($this->admin);

    actingWithTwoFactor($this->admin)
        ->patch(($this->url)($own), ['role' => 'member'])
        ->assertSessionHasErrors('membership');

    expect($own->fresh()->role)->toBe(MembershipRole::Admin);
});

it('lets admins set their own early booking entitlement', function () {
    $own = membershipOf($this->admin);

    actingWithTwoFactor($this->admin)
        ->patch(($this->url)($own), ['advance_access' => 'board'])
        ->assertSessionHasNoErrors();

    expect($own->fresh()->advance_access)->toBe(AdvanceAccess::Board);
});

it('validates status values', function () {
    $membership = membershipOf(member($this->fanclub));

    actingWithTwoFactor($this->admin)
        ->patch(($this->url)($membership), ['status' => 'pending'])
        ->assertSessionHasErrors('status');

    actingWithTwoFactor($this->admin)
        ->patch(($this->url)($membership), ['advance_access' => 'king'])
        ->assertSessionHasErrors('advance_access');
});

it('denies members access to the admin area', function () {
    $user = member($this->fanclub);

    actingWithTwoFactor($user)->get("/{$this->fanclub->slug}/admin")->assertForbidden();
});

it('denies blocked admins access to the admin area', function () {
    membershipOf($this->admin)->forceFill(['status' => MembershipStatus::Blocked])->saveQuietly();

    actingWithTwoFactor($this->admin)->get("/{$this->fanclub->slug}/admin")->assertForbidden();
});

it('redirects guests to the fanclub login', function () {
    $this->get("/{$this->fanclub->slug}/admin")->assertRedirect("/{$this->fanclub->slug}/anmelden");
});

it('shows the dashboard with counts and the second admin hint', function () {
    member($this->fanclub, 'pending');
    member($this->fanclub);

    actingWithTwoFactor($this->admin)->get("/{$this->fanclub->slug}/admin")
        ->assertOk()
        ->assertSee('Offene Registrierungen')
        ->assertSee('mindestens einen zweiten Admin');
});
