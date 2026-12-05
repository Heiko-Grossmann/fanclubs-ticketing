<?php

use App\Http\Middleware\RequireTwoFactor;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\MemberListEntry;
use App\Models\Membership;
use App\Models\SupportSession;
use App\Models\Trip;
use App\Models\User;
use App\Support\SupportAccess;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create(['slug' => 'nordkurve']);
    $this->other = Fanclub::factory()->create(['slug' => 'suedkurve']);
    $this->platformAdmin = User::factory()->platformAdmin()->withTwoFactor()->create();
    $this->supporter = User::factory()->platformSupport()->withTwoFactor()->create();
});

function startSupport(User $user, Fanclub $fanclub, string $reason = 'Anfrage per Mail zur Zahlungsaufforderung'): TestCase
{
    $test = actingWithTwoFactor($user);
    $test->post('/plattform/support/sitzungen', ['fanclub_id' => $fanclub->id, 'reason' => $reason])
        ->assertRedirect("/{$fanclub->slug}/admin")
        ->assertSessionHasNoErrors();

    return $test;
}

it('keeps platform staff out of a fanclub admin area without a support session', function () {
    actingWithTwoFactor($this->supporter)->get('/nordkurve/admin')->assertRedirect('/plattform/support');
    actingWithTwoFactor($this->platformAdmin)->get('/nordkurve/admin')->assertRedirect('/plattform/support');

    // ordinary members still get a 403
    actingWithTwoFactor(member($this->fanclub))->get('/nordkurve/admin')->assertForbidden();
});

it('opens the admin area with a support session and logs start and reason', function () {
    startSupport($this->supporter, $this->fanclub)
        ->get('/nordkurve/admin')
        ->assertOk()
        ->assertSee('Support-Sitzung')
        ->assertSee('Anfrage per Mail zur Zahlungsaufforderung');

    $session = SupportSession::sole();
    expect($session->user_id)->toBe($this->supporter->id)
        ->and($session->fanclub_id)->toBe($this->fanclub->id)
        ->and($session->expires_at->diffInMinutes($session->started_at, true))->toEqual(SupportAccess::minutes());

    $log = AuditLog::where('action', 'support.session_started')->sole();
    expect($log->fanclub_id)->toBe($this->fanclub->id)
        ->and($log->support_session_id)->toBe($session->id)
        ->and($log->data['reason'])->toBe('Anfrage per Mail zur Zahlungsaufforderung');

    // platform log shows plain text, not the action key
    actingWithTwoFactor($this->platformAdmin)->get('/plattform/fanclubs/nordkurve')
        ->assertOk()
        ->assertSee('Support-Sitzung gestartet</b>: Anfrage per Mail zur Zahlungsaufforderung', false)
        ->assertDontSee('support.session_started')
        ->assertDontSee('Grundlage für die Abrechnung');
});

it('lets platform admins use support sessions too', function () {
    startSupport($this->platformAdmin, $this->fanclub)->get('/nordkurve/admin/mitglieder')->assertOk();
});

it('marks admin actions during a support session in the audit log', function () {
    $user = member($this->fanclub, 'pending');
    $membership = Membership::acrossFanclubs()->where('user_id', $user->id)->sole();

    startSupport($this->supporter, $this->fanclub)
        ->patch("/nordkurve/admin/mitglieder/{$membership->id}", ['status' => 'active'])
        ->assertSessionHasNoErrors();

    $log = AuditLog::where('action', 'membership.approved')->sole();
    expect($log->user_id)->toBe($this->supporter->id)
        ->and($log->support_session_id)->toBe(SupportSession::sole()->id)
        ->and($log->isSupport())->toBeTrue();
});

it('does not mark actions of the fanclub admins themselves', function () {
    $admin = fanclubAdmin($this->fanclub);
    $membership = Membership::acrossFanclubs()->where('user_id', member($this->fanclub, 'pending')->id)->sole();

    actingWithTwoFactor($admin)->patch("/nordkurve/admin/mitglieder/{$membership->id}", ['status' => 'active']);

    expect(AuditLog::where('action', 'membership.approved')->sole()->support_session_id)->toBeNull();
});

it('binds a support session to its fanclub', function () {
    startSupport($this->supporter, $this->fanclub)
        ->get('/suedkurve/admin')
        ->assertRedirect('/plattform/support');
});

it('ends support sessions after the time limit', function () {
    $test = startSupport($this->supporter, $this->fanclub);
    $test->get('/nordkurve/admin')->assertOk();

    $this->travel(SupportAccess::minutes() + 1)->minutes();

    $test->get('/nordkurve/admin')->assertRedirect('/plattform/support');
});

it('ends a support session on request and logs it', function () {
    $test = startSupport($this->supporter, $this->fanclub);

    $test->post('/plattform/support/sitzungen/beenden')->assertRedirect('/plattform/support');

    expect(SupportSession::sole()->ended_at)->not->toBeNull();
    $log = AuditLog::where('action', 'support.session_ended')->sole();
    expect($log->fanclub_id)->toBe($this->fanclub->id)->and($log->isSupport())->toBeTrue();

    $test->get('/nordkurve/admin')->assertRedirect('/plattform/support');
});

it('ends the previous session when a new one starts', function () {
    startSupport($this->supporter, $this->fanclub);
    startSupport($this->supporter, $this->other)->get('/nordkurve/admin')->assertRedirect('/plattform/support');

    expect(SupportSession::active()->sole()->fanclub_id)->toBe($this->other->id);
});

it('ends the support session on logout', function () {
    startSupport($this->supporter, $this->fanclub)->post('/nordkurve/abmelden');

    expect(SupportSession::active()->count())->toBe(0);
});

it('requires a reason and an active fanclub', function () {
    $suspended = Fanclub::factory()->suspended()->create();

    actingWithTwoFactor($this->supporter)
        ->post('/plattform/support/sitzungen', ['fanclub_id' => $this->fanclub->id, 'reason' => ''])
        ->assertSessionHasErrors('reason');
    actingWithTwoFactor($this->supporter)
        ->post('/plattform/support/sitzungen', ['fanclub_id' => $suspended->id, 'reason' => 'Prüfung der Sperre'])
        ->assertSessionHasErrors('fanclub_id');

    expect(SupportSession::count())->toBe(0);
});

it('shows support sessions to the fanclub admins', function () {
    startSupport($this->supporter, $this->fanclub);
    startSupport($this->supporter, $this->other, 'Frage zur Busliste');

    actingWithTwoFactor(fanclubAdmin($this->fanclub))->get('/nordkurve/admin')
        ->assertOk()
        ->assertSee('Support-Zugriffe (1)')
        ->assertSee($this->supporter->full_name)
        ->assertSee('Anfrage per Mail zur Zahlungsaufforderung')
        ->assertDontSee('Frage zur Busliste');
});

it('requires two-factor login for support users', function () {
    $user = User::factory()->platformSupport()->create();

    $this->actingAs($user)->get('/plattform/support')->assertRedirect('/zwei-faktor/einrichten');
});

it('lets support users log in to the support area only', function () {
    $code = requestLoginCode('/plattform/anmelden', $this->supporter->email);

    $this->post('/plattform/anmelden/code', ['code' => $code])->assertRedirect('/plattform/support');

    $this->withSession([RequireTwoFactor::SESSION_KEY => $this->supporter->id]);
    $this->get('/plattform/support')->assertOk()->assertDontSee('Support-Benutzer hinzufügen');
    $this->get('/plattform')->assertForbidden();
});

it('lets platform admins add and remove support users', function () {
    actingWithTwoFactor($this->platformAdmin)
        ->post('/plattform/support/team', ['first_name' => 'Sven', 'last_name' => 'Hilfreich', 'email' => 'Sven@Example.test'])
        ->assertSessionHasNoErrors();

    $sven = User::where('email', 'sven@example.test')->sole();
    expect($sven->is_platform_support)->toBeTrue()
        ->and(AuditLog::where('action', 'platform_support.granted')->sole()->subject_id)->toBe($sven->id);

    // open session is ended on removal
    SupportSession::create([
        'fanclub_id' => $this->fanclub->id, 'user_id' => $sven->id, 'reason' => 'Test',
        'started_at' => now(), 'expires_at' => now()->addHour(),
    ]);

    actingWithTwoFactor($this->platformAdmin)->delete("/plattform/support/team/{$sven->id}")->assertSessionHasNoErrors();

    expect($sven->fresh()->is_platform_support)->toBeFalse()
        ->and(SupportSession::active()->count())->toBe(0)
        ->and(AuditLog::where('action', 'platform_support.revoked')->exists())->toBeTrue();
});

it('does not let support users manage the support team', function () {
    actingWithTwoFactor($this->supporter)
        ->post('/plattform/support/team', ['first_name' => 'Eva', 'last_name' => 'Ehrgeiz', 'email' => 'eva@example.test'])
        ->assertForbidden();
    actingWithTwoFactor($this->supporter)->delete("/plattform/support/team/{$this->supporter->id}")->assertForbidden();

    expect(User::where('email', 'eva@example.test')->exists())->toBeFalse();
});

it('does not change platform admins via the support team', function () {
    actingWithTwoFactor($this->platformAdmin)
        ->post('/plattform/support/team', ['first_name' => 'X', 'last_name' => 'Y', 'email' => $this->platformAdmin->email])
        ->assertSessionHasErrors('email');
});

it('lets platform admins reset the two-factor login of platform staff, but not their own', function () {
    $otherAdmin = User::factory()->platformAdmin()->withTwoFactor()->create();

    actingWithTwoFactor($this->platformAdmin)->post("/plattform/support/team/{$this->supporter->id}/zwei-faktor")->assertSessionHasNoErrors();
    actingWithTwoFactor($this->platformAdmin)->post("/plattform/support/team/{$otherAdmin->id}/zwei-faktor")->assertSessionHasNoErrors();
    actingWithTwoFactor($this->platformAdmin)->post("/plattform/support/team/{$this->platformAdmin->id}/zwei-faktor")->assertForbidden();

    expect($this->supporter->fresh()->hasTwoFactorEnabled())->toBeFalse()
        ->and($otherAdmin->fresh()->hasTwoFactorEnabled())->toBeFalse()
        ->and($this->platformAdmin->fresh()->hasTwoFactorEnabled())->toBeTrue()
        ->and(AuditLog::where('action', 'two_factor.reset')->count())->toBe(2);

    // only platform staff via this route; support users may not reset anyone
    $member = member($this->fanclub);
    actingWithTwoFactor($this->platformAdmin)->post("/plattform/support/team/{$member->id}/zwei-faktor")->assertNotFound();
    actingWithTwoFactor(User::factory()->platformSupport()->withTwoFactor()->create())
        ->post("/plattform/support/team/{$this->platformAdmin->id}/zwei-faktor")->assertForbidden();
});

it('never creates memberships for platform staff accounts', function () {
    expect(fn () => Membership::factory()->for($this->fanclub)->for($this->supporter)->create())
        ->toThrow(LogicException::class);

    // requesting access in a fanclub does nothing for staff
    actingWithTwoFactor($this->supporter)->post('/nordkurve/mitgliedschaft')->assertRedirect('/nordkurve');
    actingWithTwoFactor($this->supporter)->get('/nordkurve')->assertSee('Support-Sitzung starten');

    expect(Membership::acrossFanclubs()->where('user_id', $this->supporter->id)->exists())->toBeFalse();
});

it('does not activate staff accounts via the member list', function () {
    MemberListEntry::acrossFanclubs()->create([
        'fanclub_id' => $this->fanclub->id, 'first_name' => 'Sven', 'last_name' => 'Support', 'email' => $this->supporter->email,
    ]);

    $code = requestLoginCode('/nordkurve/anmelden', $this->supporter->email);
    $this->post('/nordkurve/anmelden/code', ['code' => $code]);

    expect(Membership::acrossFanclubs()->where('user_id', $this->supporter->id)->exists())->toBeFalse();
});

it('does not grant the support role to accounts with a fanclub membership', function () {
    $member = member($this->fanclub);

    actingWithTwoFactor($this->platformAdmin)
        ->post('/plattform/support/team', ['first_name' => 'M', 'last_name' => 'M', 'email' => $member->email])
        ->assertSessionHasErrors('email');

    expect($member->fresh()->is_platform_support)->toBeFalse();
});

it('does not approve a fanclub request with a staff address as first admin', function () {
    $request = Fanclub::factory()->requested()->create(['contact_email' => $this->supporter->email]);

    actingWithTwoFactor($this->platformAdmin)->post("/plattform/fanclubs/{$request->slug}/freischalten")
        ->assertSessionHasErrors('admins');

    expect($request->fresh()->isActive())->toBeFalse();
});

it('shows the member view read-only during a support session', function () {
    $trip = Trip::factory()->for($this->fanclub)->inMemberPhase()->withCategories([['Stehplatz', 5, 1800]])
        ->create(['opponent' => 'FC Hafenstadt', 'match_date' => today()->addDays(5)]);

    // without a session: only the hint card
    actingWithTwoFactor($this->supporter)->get('/nordkurve')->assertSee('Support-Sitzung starten')->assertDontSee('FC Hafenstadt');
    actingWithTwoFactor($this->supporter)->get("/nordkurve/fahrten/{$trip->id}")->assertRedirect('/nordkurve');

    $test = startSupport($this->supporter, $this->fanclub);
    $test->get('/nordkurve')->assertOk()->assertSee('Mitgliederansicht')->assertSee('FC Hafenstadt')->assertDontSee('Support-Sitzung starten');
    $test->get("/nordkurve/fahrten/{$trip->id}")->assertOk()
        ->assertSee('Vorschau im Support')
        ->assertDontSee("/fahrten/{$trip->id}/buchen", false);

    // booking is refused on the server, nothing is created
    $test->post(bookingUrl($trip), bookingPayload($trip))->assertForbidden();
    expect(itemsOf($trip))->toHaveCount(0)
        ->and(Membership::acrossFanclubs()->where('user_id', $this->supporter->id)->exists())->toBeFalse();

    // sanity check: a member in the same phase does get the form
    actingWithTwoFactor(member($this->fanclub))->get("/nordkurve/fahrten/{$trip->id}")->assertSee("/fahrten/{$trip->id}/buchen", false);
});

it('shows draft trips in the member view during a support session, like for admins', function () {
    $draft = Trip::factory()->for($this->fanclub)->draft()->withCategories([['Stehplatz', 5, 1800]])
        ->create(['opponent' => 'FC Entwurf', 'match_date' => today()->addDays(5)]);

    startSupport($this->supporter, $this->fanclub)
        ->get("/nordkurve/fahrten/{$draft->id}")->assertOk()->assertSee('FC Entwurf');

    // ordinary members still don't see drafts
    actingWithTwoFactor(member($this->fanclub))->get("/nordkurve/fahrten/{$draft->id}")->assertNotFound();
});

it('does not affect members while a support session is running', function () {
    $trip = Trip::factory()->for($this->fanclub)->inMemberPhase()->withCategories([['Stehplatz', 5, 1800]])
        ->create(['match_date' => today()->addDays(5)]);
    startSupport($this->supporter, $this->fanclub);

    $member = member($this->fanclub);
    $this->actingAs($member)->post(bookingUrl($trip), bookingPayload($trip))->assertSessionHasNoErrors();

    expect(itemsOf($trip))->toHaveCount(1);
});
