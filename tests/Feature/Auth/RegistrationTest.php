<?php

use App\Enums\MembershipStatus;
use App\Mail\MembershipRequestedMail;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;
use App\Tenancy\CurrentFanclub;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->base = "/{$this->fanclub->slug}";
});

it('registers an unknown email address as pending member after code confirmation', function () {
    $admin = fanclubAdmin($this->fanclub);
    $code = requestLoginCode("{$this->base}/anmelden", 'neu@example.test');

    $this->post("{$this->base}/anmelden/code", ['code' => $code, 'remember' => '1'])
        ->assertRedirect("{$this->base}/registrieren");
    $this->assertGuest();

    $this->get("{$this->base}/registrieren")->assertOk()->assertSee('neu@example.test');

    $this->post("{$this->base}/registrieren", ['first_name' => 'Nina', 'last_name' => 'Albrecht'])
        ->assertRedirect($this->base);

    $user = User::where('email', 'neu@example.test')->sole();
    expect($user->full_name)->toBe('Nina Albrecht')
        ->and($user->email_verified_at)->not->toBeNull();
    $this->assertAuthenticatedAs($user);

    $membership = app(CurrentFanclub::class)->runAs($this->fanclub, fn () => $user->memberships()->sole());
    expect($membership->status)->toBe(MembershipStatus::Pending);

    Mail::assertQueued(MembershipRequestedMail::class, fn ($mail) => $mail->hasTo($admin->email));

    $this->get($this->base)->assertOk()->assertSee('wartet auf Freigabe');
});

it('requires a confirmed email address before registration', function () {
    $this->get("{$this->base}/registrieren")->assertRedirect("{$this->base}/anmelden");
    $this->post("{$this->base}/registrieren", ['first_name' => 'A', 'last_name' => 'B'])->assertRedirect("{$this->base}/anmelden");

    expect(User::count())->toBe(0);
});

it('expires the confirmed email after 30 minutes', function () {
    $code = requestLoginCode("{$this->base}/anmelden", 'neu@example.test');
    $this->post("{$this->base}/anmelden/code", ['code' => $code]);

    $this->travel(31)->minutes();

    $this->post("{$this->base}/registrieren", ['first_name' => 'A', 'last_name' => 'B'])->assertRedirect("{$this->base}/anmelden");
    expect(User::count())->toBe(0);
});

it('lets a member of another fanclub request access with the same account', function () {
    $other = Fanclub::factory()->create();
    $user = member($other);

    $this->actingAs($user)->get($this->base)->assertOk()->assertSee('Zugang anfragen');

    $this->actingAs($user)->post("{$this->base}/mitgliedschaft")->assertRedirect($this->base);

    $statuses = Membership::acrossFanclubs()->where('user_id', $user->id)->pluck('status', 'fanclub_id');
    expect($statuses[$other->id])->toBe(MembershipStatus::Active)
        ->and($statuses[$this->fanclub->id])->toBe(MembershipStatus::Pending);
});

it('does not create a second membership when access is requested twice', function () {
    $user = member($this->fanclub, 'pending');

    $this->actingAs($user)->post("{$this->base}/mitgliedschaft");

    expect(Membership::acrossFanclubs()->where('user_id', $user->id)->count())->toBe(1);
});

it('shows blocked members no access', function () {
    $user = member($this->fanclub, 'blocked');

    $this->actingAs($user)->get($this->base)->assertOk()->assertSee('Kein Zugang')->assertDontSee('Kommende Fahrten');
});
