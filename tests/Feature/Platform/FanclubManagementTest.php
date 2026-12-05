<?php

use App\Enums\MembershipRole;
use App\Enums\OrderItemStatus;
use App\Mail\FanclubAdminAddedMail;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\FanclubSlugRedirect;
use App\Models\Membership;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Models\User;
use App\Support\FanclubUsage;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->platformAdmin = User::factory()->platformAdmin()->withTwoFactor()->create();
    $this->fanclub = Fanclub::factory()->create(['slug' => 'nordkurve']);
    $this->admin = fanclubAdmin($this->fanclub);
    $this->url = '/plattform/fanclubs/nordkurve';
});

function adminRoles(Fanclub $fanclub): array
{
    return Membership::acrossFanclubs()->where('fanclub_id', $fanclub->id)->with('user')->get()
        ->mapWithKeys(fn ($m) => [$m->user->email => $m->role])->all();
}

it('shows the fanclub with admins, usage and contract data', function () {
    $this->fanclub->update(['plan' => 'basic', 'member_limit' => 500, 'contract_ends_at' => '2027-06-30']);
    member($this->fanclub);

    actingWithTwoFactor($this->platformAdmin)->get($this->url)
        ->assertOk()
        ->assertSee('Basis')->assertSee('von 500 Zugängen belegt')->assertSee('30.06.2027')
        ->assertSee($this->admin->email)
        ->assertSee('Nutzung je Spielmonat');
});

it('is only reachable for platform admins', function () {
    actingWithTwoFactor($this->admin)->get($this->url)->assertForbidden();
});

it('edits name, plan and contract end, logged', function () {
    actingWithTwoFactor($this->platformAdmin)->put($this->url, [
        'name' => 'Fanclub Nordkurve e.V.', 'slug' => 'nordkurve', 'plan' => 'basic', 'size' => '500', 'contract_ends_at' => '2027-12-31',
    ])->assertRedirect($this->url)->assertSessionHasNoErrors();

    $fanclub = $this->fanclub->fresh();
    expect($fanclub->name)->toBe('Fanclub Nordkurve e.V.')
        ->and($fanclub->plan)->toBe('basic')
        ->and($fanclub->member_limit)->toBe(500)
        ->and($fanclub->contract_ends_at->toDateString())->toBe('2027-12-31');

    $log = AuditLog::where('action', 'fanclub.updated')->sole();
    expect($log->data)->toHaveKeys(['name', 'plan', 'member_limit', 'contract_ends_at'])
        ->and($log->data['contract_ends_at'])->toBe(['from' => null, 'to' => '2027-12-31']);
});

it('changes the address and redirects old links', function () {
    $trip = Trip::factory()->for($this->fanclub)->inMemberPhase()->withCategories([['Stehplatz', 5, 1800]])->create();

    actingWithTwoFactor($this->platformAdmin)->put($this->url, ['name' => $this->fanclub->name, 'slug' => 'nordkurve-ev', 'plan' => 'basic', 'size' => '500'])
        ->assertRedirect('/plattform/fanclubs/nordkurve-ev');

    expect($this->fanclub->fresh()->slug)->toBe('nordkurve-ev');

    $this->get('/nordkurve')->assertRedirect('/nordkurve-ev')->assertStatus(301);
    $this->get("/nordkurve/fahrten/{$trip->id}?x=1")->assertRedirect("/nordkurve-ev/fahrten/{$trip->id}?x=1");
    $this->post('/nordkurve/anmelden', ['email' => 'a@example.test'])->assertNotFound();

    // old address stays reserved for this fanclub
    $this->post('/fanclub-anfragen', [
        'name' => 'X', 'slug' => 'nordkurve', 'contact_first_name' => 'A', 'contact_last_name' => 'B', 'contact_email' => 'a@example.test',
    ])->assertSessionHasErrors('slug');

    // ... but the fanclub itself may go back to it
    actingWithTwoFactor($this->platformAdmin)->put('/plattform/fanclubs/nordkurve-ev', ['name' => $this->fanclub->name, 'slug' => 'nordkurve', 'plan' => 'basic', 'size' => '500'])
        ->assertSessionHasNoErrors();
    expect(FanclubSlugRedirect::pluck('slug')->all())->toBe(['nordkurve-ev']);
    $this->get('/nordkurve')->assertOk();
});

it('refuses taken or reserved addresses', function (string $slug) {
    Fanclub::factory()->create(['slug' => 'suedkurve']);

    actingWithTwoFactor($this->platformAdmin)->put($this->url, ['name' => 'X', 'slug' => $slug])->assertSessionHasErrors('slug');
})->with(['suedkurve', 'plattform', 'neu', 'Gross Buchstaben']);

it('adds an existing user or a new account as admin and informs them', function () {
    $member = member($this->fanclub);

    actingWithTwoFactor($this->platformAdmin)->post("{$this->url}/admins", ['email' => strtoupper($member->email)])->assertSessionHasNoErrors();
    actingWithTwoFactor($this->platformAdmin)->post("{$this->url}/admins", ['email' => 'neu@example.test', 'first_name' => 'Nina', 'last_name' => 'Neu'])->assertSessionHasNoErrors();

    $roles = adminRoles($this->fanclub);
    expect($roles[$member->email])->toBe(MembershipRole::Admin)
        ->and($roles['neu@example.test'])->toBe(MembershipRole::Admin);

    Mail::assertQueued(FanclubAdminAddedMail::class, 2);
    expect(AuditLog::where('action', 'fanclub_admin.added')->count())->toBe(2);
});

it('needs a name for new accounts and refuses duplicates', function () {
    actingWithTwoFactor($this->platformAdmin)->post("{$this->url}/admins", ['email' => 'neu@example.test'])->assertSessionHasErrors('first_name');
    actingWithTwoFactor($this->platformAdmin)->post("{$this->url}/admins", ['email' => $this->admin->email])->assertSessionHasErrors('email');

    expect(User::where('email', 'neu@example.test')->exists())->toBeFalse();
});

it('removes admin rights but never the last admin', function () {
    actingWithTwoFactor($this->platformAdmin)->delete("{$this->url}/admins/{$this->admin->id}")->assertSessionHasErrors('admins');
    expect(adminRoles($this->fanclub)[$this->admin->email])->toBe(MembershipRole::Admin);

    $second = fanclubAdmin($this->fanclub);
    actingWithTwoFactor($this->platformAdmin)->delete("{$this->url}/admins/{$this->admin->id}")->assertSessionHasNoErrors();

    expect(adminRoles($this->fanclub)[$this->admin->email])->toBe(MembershipRole::Member)
        ->and(adminRoles($this->fanclub)[$second->email])->toBe(MembershipRole::Admin);
});

it('does not touch admins of other fanclubs', function () {
    $other = Fanclub::factory()->create();
    $foreignAdmin = fanclubAdmin($other);
    fanclubAdmin($other);
    fanclubAdmin($this->fanclub);

    actingWithTwoFactor($this->platformAdmin)->delete("{$this->url}/admins/{$foreignAdmin->id}")->assertNotFound();
    actingWithTwoFactor($this->platformAdmin)->post("{$this->url}/admins/{$foreignAdmin->id}/zwei-faktor")->assertNotFound();

    expect(adminRoles($other)[$foreignAdmin->email])->toBe(MembershipRole::Admin)
        ->and($foreignAdmin->fresh()->hasTwoFactorEnabled())->toBeTrue();
});

it('resets the two-factor login of a fanclub admin, logged', function () {
    actingWithTwoFactor($this->platformAdmin)->post("{$this->url}/admins/{$this->admin->id}/zwei-faktor")->assertSessionHasNoErrors();

    expect($this->admin->fresh()->hasTwoFactorEnabled())->toBeFalse()
        ->and(AuditLog::where('action', 'two_factor.reset')->sole()->fanclub_id)->toBe($this->fanclub->id);
});

it('does not make platform staff accounts fanclub admins', function () {
    $support = User::factory()->platformSupport()->create();

    actingWithTwoFactor($this->platformAdmin)->post("{$this->url}/admins", ['email' => $support->email])->assertSessionHasErrors('email');
    actingWithTwoFactor($this->platformAdmin)->post("{$this->url}/admins", ['email' => $this->platformAdmin->email])->assertSessionHasErrors('email');

    expect(Membership::acrossFanclubs()->whereIn('user_id', [$support->id, $this->platformAdmin->id])->exists())->toBeFalse();
});

it('counts usage per match month', function () {
    $trip = Trip::factory()->for($this->fanclub)->inMemberPhase()->withCategories([['Stehplatz', 5, 1800]])
        ->create(['bus_seats' => 10, 'match_date' => today()->addDays(5)]);
    Trip::factory()->for($this->fanclub)->draft()->create(['match_date' => today()->addDays(5)]);
    $member = member($this->fanclub);
    $this->actingAs($member)->post(bookingUrl($trip), bookingPayload($trip, [['Stehplatz'], ['Stehplatz']], [['Bea', 'Bus']]))->assertSessionHasNoErrors();
    OrderItem::acrossFanclubs()->orderBy('id')->first()->forceFill(['status' => OrderItemStatus::Paid])->save();

    $usage = FanclubUsage::for($this->fanclub);
    $month = collect($usage['months'])->firstWhere('month', $trip->match_date->format('Y-m'));

    expect($usage['trips'])->toBe(1)
        ->and($usage['admins'])->toBe(1)
        ->and($month)->toMatchArray(['trips' => 1, 'orders' => 1, 'tickets' => 2, 'paid' => 1]);
});
