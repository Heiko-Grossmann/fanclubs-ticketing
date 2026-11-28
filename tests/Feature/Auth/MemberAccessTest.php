<?php

use App\Enums\MembershipStatus;
use App\Mail\MembershipApprovedMail;
use App\Mail\MembershipRequestedMail;
use App\Mail\MemberWelcomeMail;
use App\Models\Fanclub;
use App\Models\MemberListEntry;
use App\Models\Membership;
use App\Models\Trip;
use App\Models\User;
use App\Tenancy\CurrentFanclub;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->base = "/{$this->fanclub->slug}";
    $this->admin = fanclubAdmin($this->fanclub);
});

function listEntry(Fanclub $fanclub, string $first, string $last, ?string $email = null): MemberListEntry
{
    return app(CurrentFanclub::class)->runAs($fanclub, fn () => MemberListEntry::create(['first_name' => $first, 'last_name' => $last, 'email' => $email]));
}

function accessOf(Fanclub $fanclub, User $user): ?Membership
{
    return Membership::acrossFanclubs()->where('fanclub_id', $fanclub->id)->where('user_id', $user->id)->first();
}

it('activates a listed address on its first login without registration', function () {
    listEntry($this->fanclub, 'Lena', 'Hofmann', 'Lena@Example.test');
    $code = requestLoginCode("{$this->base}/anmelden", 'lena@example.test');

    $this->post("{$this->base}/anmelden/code", ['code' => $code])
        ->assertRedirect($this->base)
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'als Mitglied freigeschaltet'));

    $user = User::where('email', 'lena@example.test')->sole();
    $membership = accessOf($this->fanclub, $user);
    expect($user->full_name)->toBe('Lena Hofmann')
        ->and($membership->status)->toBe(MembershipStatus::Active)
        ->and($membership->is_club_member)->toBeTrue();
    $this->assertAuthenticatedAs($user);
    Mail::assertNotQueued(MembershipRequestedMail::class);
});

it('keeps unknown addresses pending as non-members', function () {
    listEntry($this->fanclub, 'Lena', 'Hofmann', 'lena@example.test');
    $code = requestLoginCode("{$this->base}/anmelden", 'fremd@example.test');

    $this->post("{$this->base}/anmelden/code", ['code' => $code])->assertRedirect("{$this->base}/registrieren");
    $this->post("{$this->base}/registrieren", ['first_name' => 'Fritz', 'last_name' => 'Fremd']);

    $membership = accessOf($this->fanclub, User::where('email', 'fremd@example.test')->sole());
    expect($membership->status)->toBe(MembershipStatus::Pending)
        ->and($membership->is_club_member)->toBeFalse();
});

it('activates a pending registration and accounts of other fanclubs once the address is listed', function () {
    $pending = member($this->fanclub, 'pending');
    $other = Fanclub::factory()->create();
    $foreign = member($other);

    listEntry($this->fanclub, 'Pia', 'Pending', $pending->email);
    listEntry($this->fanclub, 'Fred', 'Foreign', $foreign->email);
    listEntry($other, 'Nur', 'Dort', 'nur-dort@example.test');

    $code = requestLoginCode("{$this->base}/anmelden", $pending->email);
    $this->post("{$this->base}/anmelden/code", ['code' => $code]);
    expect(accessOf($this->fanclub, $pending)->status)->toBe(MembershipStatus::Active);

    auth()->logout();
    $code = requestLoginCode("{$this->base}/anmelden", $foreign->email);
    $this->post("{$this->base}/anmelden/code", ['code' => $code]);
    expect(accessOf($this->fanclub, $foreign)->is_club_member)->toBeTrue();

    // listed only in the other fanclub: no shortcut here
    auth()->logout();
    $code = requestLoginCode("{$this->base}/anmelden", 'nur-dort@example.test');
    $this->post("{$this->base}/anmelden/code", ['code' => $code])->assertRedirect("{$this->base}/registrieren");
});

it('does not reactivate blocked accounts via the list', function () {
    $blocked = member($this->fanclub, 'blocked');
    listEntry($this->fanclub, 'Bea', 'Blocked', $blocked->email);

    $code = requestLoginCode("{$this->base}/anmelden", $blocked->email);
    $this->post("{$this->base}/anmelden/code", ['code' => $code]);

    expect(accessOf($this->fanclub, $blocked)->status)->toBe(MembershipStatus::Blocked);
});

it('lets non-member accounts book only after the release, then for anyone', function () {
    $guest = User::factory()->create(['first_name' => 'Tom', 'last_name' => 'Gast']);
    Membership::factory()->for($this->fanclub)->for($guest)->nonMember()->create();
    $trip = Trip::factory()->for($this->fanclub)->inMemberPhase()->withCategories([['Stehplatz', 5, 1800]])
        ->create(['bus_seats' => 10, 'members_only_until' => null]);

    $this->actingAs($guest)->get("{$this->base}/fahrten/{$trip->id}")
        ->assertOk()->assertSee('Buchung für Nichtmitglieder')->assertDontSee('id="buchen"', false);

    // with a configured release date the guest sees the countdown to it
    $trip->forceFill(['members_only_until' => now()->addDay()->setTime(19, 0)])->save();
    $this->actingAs($guest)->get("{$this->base}/fahrten/{$trip->id}")
        ->assertSee('auch für Nichtmitglieder buchbar')->assertSee($trip->fresh()->members_only_until->isoFormat('dddd, DD.MM.YYYY, HH:mm'));
    $trip->forceFill(['members_only_until' => null])->save();
    $this->actingAs($guest)->post(bookingUrl($trip), bookingPayload($trip, [['Stehplatz', 'Tom', 'Gast', false]]))
        ->assertSessionHasErrors(['booking' => 'Als Nichtmitglied kannst du erst nach der Freigabe der Restplätze buchen.']);

    $trip->forceFill(['opened_for_non_members_at' => now()->subMinute()])->save();

    $this->actingAs($guest)->post(bookingUrl($trip), bookingPayload($trip, [['Stehplatz', 'Tom', 'Gast', false], ['Stehplatz', 'Maria', 'Mitglied', true]]))
        ->assertSessionHasNoErrors();
    expect(itemsOf($trip)->pluck('is_member')->all())->toBe([false, true]);
});

it('lets members book in the member phase', function () {
    $trip = Trip::factory()->for($this->fanclub)->inMemberPhase()->withCategories([['Stehplatz', 5, 1800]])->create(['bus_seats' => 10]);

    $this->actingAs(member($this->fanclub))->post(bookingUrl($trip), bookingPayload($trip))->assertSessionHasNoErrors();
});

it('approves a registration as member or non-member and suggests the flag from the list', function () {
    listEntry($this->fanclub, 'Nina', 'Albrecht');
    $nina = User::factory()->create(['first_name' => 'Nina', 'last_name' => 'Albrecht']);
    $ninaMembership = Membership::factory()->for($this->fanclub)->for($nina)->pending()->create();
    $guest = member($this->fanclub, 'pending');
    $guestMembership = accessOf($this->fanclub, $guest);

    actingWithTwoFactor($this->admin)->get("{$this->base}/admin/mitglieder")
        ->assertOk()->assertSee('Treffer')->assertSee('als Mitglied');

    actingWithTwoFactor($this->admin)->patch("{$this->base}/admin/mitglieder/{$ninaMembership->id}", ['status' => 'active', 'is_club_member' => '1']);
    actingWithTwoFactor($this->admin)->patch("{$this->base}/admin/mitglieder/{$guestMembership->id}", ['status' => 'active', 'is_club_member' => '0']);

    expect($ninaMembership->fresh()->is_club_member)->toBeTrue()
        ->and($guestMembership->fresh()->is_club_member)->toBeFalse()
        ->and($guestMembership->fresh()->status)->toBe(MembershipStatus::Active);
    Mail::assertQueued(MembershipApprovedMail::class, 2);

    actingWithTwoFactor($this->admin)->patch("{$this->base}/admin/mitglieder/{$guestMembership->id}", ['is_club_member' => '1']);
    expect($guestMembership->fresh()->is_club_member)->toBeTrue();
});

it('imports e-mail addresses, activates existing accounts and welcomes each address once', function () {
    $pending = member($this->fanclub, 'pending');
    $active = member($this->fanclub);
    listEntry($this->fanclub, 'Ohne', 'Adresse');

    $text = "Vorname;Nachname;E-Mail\nOhne;Adresse;ohne@example.test\nNeu;Person;neu@example.test\n"
        ."Pia;Pending;{$pending->email}\nAktiv;Person;{$active->email}\nDoppelt;Adresse;neu@example.test\n";

    actingWithTwoFactor($this->admin)->post("{$this->base}/admin/mitgliederliste/import", ['text' => $text, 'mode' => 'append', 'welcome' => '1'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', fn ($s) => str_contains($s, '4 Namen importiert')
            && str_contains($s, '1 E-Mail-Adressen bei vorhandenen Namen ergänzt')
            && str_contains($s, '1 bestehende Konten als Mitglied freigeschaltet')
            && str_contains($s, '2 Begrüßungsmails verschickt'));

    $entries = MemberListEntry::acrossFanclubs()->where('fanclub_id', $this->fanclub->id)->get()->keyBy('first_name');
    expect($entries['Ohne']->email)->toBe('ohne@example.test')
        ->and($entries['Doppelt']->email)->toBeNull()
        ->and(MemberListEntry::acrossFanclubs()->where('email', 'neu@example.test')->count())->toBe(1)
        ->and(accessOf($this->fanclub, $pending)->status)->toBe(MembershipStatus::Active);

    // ohne@ and neu@; the pending account was just activated (approval mail) and the active one uses the platform
    Mail::assertQueued(MemberWelcomeMail::class, 2);
    Mail::assertQueued(MemberWelcomeMail::class, fn ($m) => $m->hasTo('neu@example.test') && str_contains($m->fanclubUrl, $this->fanclub->slug));
    Mail::assertNotQueued(MemberWelcomeMail::class, fn ($m) => $m->hasTo($active->email) || $m->hasTo($pending->email));
    Mail::assertQueued(MembershipApprovedMail::class, fn ($m) => $m->hasTo($pending->email));

    // Sending again (button) only reaches addresses not welcomed yet; replacing keeps the welcome state.
    actingWithTwoFactor($this->admin)->post("{$this->base}/admin/mitgliederliste/begruessung")
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'Keine offenen Begrüßungsmails'));
    actingWithTwoFactor($this->admin)->post("{$this->base}/admin/mitgliederliste/import", ['text' => "Neu;Person;neu@example.test\n", 'mode' => 'replace']);
    actingWithTwoFactor($this->admin)->post("{$this->base}/admin/mitgliederliste/begruessung");
    Mail::assertQueued(MemberWelcomeMail::class, 2);
});

it('adds a single person with e-mail and validates duplicates', function () {
    listEntry($this->fanclub, 'Anna', 'Berg', 'anna@example.test');

    actingWithTwoFactor($this->admin)->post("{$this->base}/admin/mitgliederliste", ['first_name' => 'Ben', 'last_name' => 'Kurz', 'email' => 'ANNA@example.test'])
        ->assertSessionHasErrors('email');
    actingWithTwoFactor($this->admin)->post("{$this->base}/admin/mitgliederliste", ['first_name' => 'Ben', 'last_name' => 'Kurz', 'email' => 'ben@example.test', 'welcome' => '1'])
        ->assertSessionHasNoErrors();

    Mail::assertQueued(MemberWelcomeMail::class, fn ($m) => $m->hasTo('ben@example.test'));
});
