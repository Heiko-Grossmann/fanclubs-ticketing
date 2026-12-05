<?php

use App\Enums\FanclubStatus;
use App\Enums\MembershipStatus;
use App\Mail\DemoEndingMail;
use App\Mail\MemberLimitMail;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\MemberListEntry;
use App\Models\Membership;
use App\Models\User;
use App\Support\AuditLabels;
use App\Support\MemberLimit;
use App\Tenancy\CurrentFanclub;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->platformAdmin = User::factory()->platformAdmin()->withTwoFactor()->create();
    $this->fanclub = Fanclub::factory()->create(['name' => 'Nordkurve Süd', 'slug' => 'nordkurve', 'plan' => 'basic', 'member_limit' => 3]);
    $this->admin = fanclubAdmin($this->fanclub);
    member($this->fanclub);
});

/** Membership count of the test fanclub (all states). */
function membershipsOf(Fanclub $fanclub): int
{
    return Membership::acrossFanclubs()->where('fanclub_id', $fanclub->id)->count();
}

it('sets plan and size, custom size with a number, premium not selectable', function () {
    $url = '/plattform/fanclubs/nordkurve';

    actingWithTwoFactor($this->platformAdmin)->get("{$url}/bearbeiten")->assertOk()
        ->assertSee('Demo (30 Tage)')->assertSee('kostenfrei')
        ->assertSee('Premium (ab Banking-Anbindung)')
        ->assertSee('individuell');

    actingWithTwoFactor($this->platformAdmin)->put($url, ['name' => 'Nordkurve Süd', 'slug' => 'nordkurve', 'plan' => 'free', 'size' => 'custom', 'member_limit_custom' => 750])
        ->assertSessionHasNoErrors();
    expect($this->fanclub->fresh())->plan->toBe('free')->member_limit->toBe(750)
        ->and($this->fanclub->fresh()->tariffLabel())->toBe('kostenfrei · 750 Zugänge');

    actingWithTwoFactor($this->platformAdmin)->put($url, ['name' => 'Nordkurve Süd', 'slug' => 'nordkurve', 'plan' => 'premium', 'size' => '500'])
        ->assertSessionHasErrors('plan');
    actingWithTwoFactor($this->platformAdmin)->put($url, ['name' => 'Nordkurve Süd', 'slug' => 'nordkurve', 'plan' => 'basic', 'size' => 'custom'])
        ->assertSessionHasErrors('member_limit_custom');
    actingWithTwoFactor($this->platformAdmin)->put($url, ['name' => 'Nordkurve Süd', 'slug' => 'nordkurve', 'plan' => 'basic', 'size' => '300'])
        ->assertSessionHasErrors('size');
});

it('starts a demo of 30 days when switching to demo without end date', function () {
    actingWithTwoFactor($this->platformAdmin)->put('/plattform/fanclubs/nordkurve', ['name' => 'Nordkurve Süd', 'slug' => 'nordkurve', 'plan' => 'demo', 'size' => '200'])
        ->assertSessionHasNoErrors();

    expect($this->fanclub->fresh()->contract_ends_at->toDateString())->toBe(today()->addDays(30)->toDateString());
});

it('gives new fanclubs the demo tariff', function () {
    actingWithTwoFactor($this->platformAdmin)->post('/plattform/fanclubs', [
        'name' => 'Ostkurve', 'slug' => 'ostkurve', 'admin_first_name' => 'Olga', 'admin_last_name' => 'Ost', 'admin_email' => 'olga@example.test',
    ])->assertSessionHasNoErrors();

    $club = Fanclub::where('slug', 'ostkurve')->sole();
    expect($club->plan)->toBe('demo')->and($club->member_limit)->toBe(200)
        ->and($club->contract_ends_at->toDateString())->toBe(today()->addDays(30)->toDateString());
});

it('counts active and pending accesses, not blocked or rejected ones', function () {
    member($this->fanclub, 'pending');
    member($this->fanclub, 'blocked');
    member($this->fanclub, 'rejected');

    expect(MemberLimit::used($this->fanclub))->toBe(3)
        ->and(MemberLimit::isFull($this->fanclub))->toBeTrue();
});

it('refuses new registrations when the limit is reached, existing accesses keep working', function () {
    member($this->fanclub); // 3 of 3

    $code = requestLoginCode('/nordkurve/anmelden', 'neu@example.test');
    $this->post('/nordkurve/anmelden/code', ['code' => $code])
        ->assertRedirect('/nordkurve/anmelden')
        ->assertSessionHasErrors(['email' => 'Nordkurve Süd hat derzeit keine freien Zugänge auf der Plattform. Bitte wende dich an den Vorstand des Fanclubs.']);
    $this->assertGuest();

    $this->actingAs($this->admin)->get('/nordkurve')->assertOk()->assertSee('Hallo');
});

it('refuses the automatic activation via the member list when full', function () {
    member($this->fanclub);
    app(CurrentFanclub::class)->runAs($this->fanclub, fn () => MemberListEntry::create(['first_name' => 'Lisa', 'last_name' => 'Liste', 'email' => 'lisa@example.test']));

    $code = requestLoginCode('/nordkurve/anmelden', 'lisa@example.test');
    $this->post('/nordkurve/anmelden/code', ['code' => $code])->assertSessionHasErrors('email');

    expect(User::where('email', 'lisa@example.test')->exists())->toBeFalse()
        ->and(membershipsOf($this->fanclub))->toBe(3);
});

it('refuses an access request of a logged-in user when full', function () {
    member($this->fanclub);
    $other = User::factory()->create();

    $this->actingAs($other)->post('/nordkurve/mitgliedschaft')
        ->assertRedirect('/nordkurve')
        ->assertSessionHas('status', fn (string $s) => str_contains($s, 'keine freien Zugänge'));
    expect(membershipsOf($this->fanclub))->toBe(3);
});

it('blocks re-activating a blocked access when full', function () {
    $blocked = member($this->fanclub, 'blocked');
    member($this->fanclub); // 3 of 3 active
    $membership = Membership::acrossFanclubs()->where('user_id', $blocked->id)->sole();

    actingWithTwoFactor($this->admin)->patch("/nordkurve/admin/mitglieder/{$membership->id}", ['status' => 'active'])
        ->assertSessionHasErrors('membership');
    expect($membership->fresh()->status)->toBe(MembershipStatus::Blocked);
});

it('mails at 90 percent once and at 100 percent once', function () {
    $this->fanclub->update(['member_limit' => 10]);
    foreach (range(1, 6) as $i) {
        member($this->fanclub); // 8 of 10
    }

    $request = function () {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/nordkurve/mitgliedschaft');
    };

    $request(); // 9 of 10 = 90 %
    Mail::assertQueued(MemberLimitMail::class, 2); // fanclub admin + platform admin
    Mail::assertQueued(MemberLimitMail::class, fn (MemberLimitMail $m) => ! $m->full && $m->used === 9 && $m->limit === 10);

    $request(); // 10 of 10 = 100 %
    Mail::assertQueued(MemberLimitMail::class, 4);
    Mail::assertQueued(MemberLimitMail::class, fn (MemberLimitMail $m) => $m->full);

    $request(); // refused, no further mail
    Mail::assertQueued(MemberLimitMail::class, 4);
});

it('shows tariff and usage on the admin dashboard', function () {
    $this->fanclub->update(['plan' => 'demo', 'member_limit' => 200, 'contract_ends_at' => today()->addDays(5)]);

    actingWithTwoFactor($this->admin)->get('/nordkurve/admin')->assertOk()
        ->assertSee('Demo (30 Tage) · 200 Zugänge')
        ->assertSee('2 von 200')
        ->assertSee('Demo bis '.today()->addDays(5)->isoFormat('DD.MM.YYYY'));
});

it('reminds platform admins of ending demos once per level', function () {
    $this->fanclub->update(['plan' => 'demo', 'contract_ends_at' => today()->addDays(5)]);
    Fanclub::factory()->create(['plan' => 'demo', 'contract_ends_at' => today()->addDays(20)]);
    Fanclub::factory()->create(['plan' => 'basic', 'contract_ends_at' => today()->addDays(2)]);
    Fanclub::factory()->create(['plan' => 'demo', 'contract_ends_at' => today()->subDay(), 'status' => FanclubStatus::Suspended]);

    $this->artisan('app:check-demo-plans')->assertSuccessful();
    Mail::assertQueued(DemoEndingMail::class, 1);
    Mail::assertQueued(DemoEndingMail::class, fn (DemoEndingMail $m) => ! $m->ended && $m->fanclubName === 'Nordkurve Süd' && $m->hasTo($this->platformAdmin->email));

    $this->artisan('app:check-demo-plans');
    Mail::assertQueued(DemoEndingMail::class, 1);

    $this->travel(6)->days();
    $this->artisan('app:check-demo-plans');
    Mail::assertQueued(DemoEndingMail::class, 2);
    Mail::assertQueued(DemoEndingMail::class, fn (DemoEndingMail $m) => $m->ended);
});

it('has a plain German label for plan changes in the log', function () {
    actingWithTwoFactor($this->platformAdmin)->put('/plattform/fanclubs/nordkurve', ['name' => 'Nordkurve Süd', 'slug' => 'nordkurve', 'plan' => 'free', 'size' => '500']);

    $entry = AuditLog::where('action', 'fanclub.updated')->sole();
    expect(AuditLabels::describe($entry))->toContain('Tarif Basis → kostenfrei')->toContain('Größe (Zugänge) 3 → 500');
});
