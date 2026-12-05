<?php

use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;
use App\Support\UserAgent;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->fanclub = Fanclub::factory()->create(['name' => 'Nordkurve Süd']);
    $this->other = Fanclub::factory()->create(['name' => 'Südtribüne West']);
    $this->user = fanclubAdmin($this->fanclub, treasurer: true);
    Membership::factory()->for($this->other)->for($this->user)->create(['is_club_member' => false]);
    $this->stranger = member($this->other);
});

it('shows e-mail and the role in the current fanclub in the header menu', function () {
    actingWithTwoFactor($this->user)->get("/{$this->fanclub->slug}")->assertOk()
        ->assertSee($this->user->email)
        ->assertSee('Admin · Kassenwart · Mitglied')
        ->assertSee('Mein Konto');

    actingWithTwoFactor($this->user)->get("/{$this->other->slug}")->assertOk()
        ->assertSee('Nichtmitglied')
        ->assertDontSee('Admin · Kassenwart');
});

it('shows platform roles for platform staff', function () {
    $admin = User::factory()->platformAdmin()->withTwoFactor()->create();

    actingWithTwoFactor($admin)->get('/plattform')->assertOk()
        ->assertSee($admin->email)
        ->assertSee('Plattform-Admin');
});

it('lists all fanclubs with roles on the account page, nothing of other users', function () {
    $response = $this->actingAs($this->user)->get('/konto')->assertOk()
        ->assertSee('Mein Konto')
        ->assertSee($this->user->email)
        ->assertSee('Nordkurve Süd')
        ->assertSee('Admin · Kassenwart · Mitglied')
        ->assertSee('Südtribüne West')
        ->assertSee('Nichtmitglied')
        ->assertSee('eingerichtet');

    $response->assertDontSee($this->stranger->email);

    $this->actingAs($this->user)->get("/{$this->fanclub->slug}/konto")->assertOk()->assertSee('Südtribüne West');
});

it('shows pending access with its status', function () {
    $pending = member($this->fanclub, 'pending');

    $this->actingAs($pending)->get('/konto')->assertOk()->assertSee('Zugang: Wartet auf Freigabe');
});

it('requires a login for the account page', function () {
    $this->get('/konto')->assertRedirect();
    $this->get("/{$this->fanclub->slug}/konto")->assertRedirect();
});

it('lists own devices only and signs out all other devices', function () {
    $row = fn (string $id, int $userId, string $ua) => ['id' => $id, 'user_id' => $userId, 'ip_address' => '127.0.0.1',
        'user_agent' => $ua, 'payload' => '', 'last_activity' => now()->timestamp];
    DB::table('sessions')->insert([
        $row('phone', $this->user->id, 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1'),
        $row('laptop', $this->user->id, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36 Edg/131.0'),
        $row('foreign', $this->stranger->id, 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0'),
    ]);
    $this->user->forceFill(['remember_token' => 'old-token'])->save();

    $this->actingAs($this->user)->get('/konto')
        ->assertSee('Safari unter iPhone')
        ->assertSee('Edge unter Windows')
        ->assertDontSee('Firefox unter Linux');

    $this->actingAs($this->user)->from('/konto')->post('/konto/abmelden-ueberall')
        ->assertRedirect('/konto')
        ->assertSessionHas('status');

    expect(DB::table('sessions')->pluck('id')->all())->toBe(['foreign'])
        ->and($this->user->fresh()->remember_token)->not->toBe('old-token');
    $this->assertAuthenticatedAs($this->user);
});

it('does not take "konto" as a fanclub address', function () {
    expect(Fanclub::RESERVED_SLUGS)->toContain('konto');
});

it('describes common user agents', function (string $ua, string $expected) {
    expect(UserAgent::describe($ua))->toBe($expected);
})->with([
    ['Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/605.1.15 Version/17.5 Safari/605.1.15', 'Safari unter macOS'],
    ['Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36', 'Chrome unter Android'],
    ['', 'Unbekanntes Gerät'],
]);
