<?php

use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\User;
use App\Support\ColorSchemes;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create(['slug' => 'nordkurve']);
    $this->admin = fanclubAdmin($this->fanclub);
});

it('meets WCAG AA in every color scheme', function (string $key) {
    $s = ColorSchemes::get($key);

    expect(ColorSchemes::contrast($s['primary'], '#ffffff'))->toBeGreaterThanOrEqual(4.5)
        ->and(ColorSchemes::contrast($s['accent'], $s['on_accent']))->toBeGreaterThanOrEqual(4.5)
        ->and(ColorSchemes::contrast($s['accent_ink'], '#ffffff'))->toBeGreaterThanOrEqual(4.5);
})->with(array_keys((require __DIR__.'/../../config/branding.php')['schemes']));

it('names schemes by colors only', function () {
    $colors = ['Rot', 'Weiß', 'Schwarz', 'Gelb', 'Blau', 'Navy', 'Grün'];

    foreach (array_column(ColorSchemes::all(), 'label') as $label) {
        expect(array_diff(explode('-', $label), $colors))->toBe([]);
    }
    expect(ColorSchemes::exists(config('branding.default')))->toBeTrue();
});

it('falls back to the default scheme for unknown keys', function () {
    $this->fanclub->update(['branding' => ['color_scheme' => 'unknown']]);

    expect($this->fanclub->fresh()->colorSchemeKey())->toBe('red-white');
});

it('renders the chosen scheme into the layout', function () {
    $this->fanclub->update(['branding' => ['color_scheme' => 'black-yellow']]);

    $this->get('/nordkurve')->assertOk()
        ->assertSee('--brand-accent: #fdd800', false)
        ->assertSee('--brand-on-accent: #1c1c1c', false)
        ->assertSee('--brand-accent-ink: #7a5c00', false);
});

it('lets the platform admin choose the scheme, logged', function () {
    $platformAdmin = User::factory()->platformAdmin()->withTwoFactor()->create();
    $this->fanclub->update(['plan' => 'basic', 'member_limit' => 500]);

    // dropdown with the current scheme preselected, no radio cards
    actingWithTwoFactor($platformAdmin)->get('/plattform/fanclubs/nordkurve/bearbeiten')
        ->assertOk()->assertSee('Schwarz-Gelb')
        ->assertSee('<select name="color_scheme"', false)
        ->assertSee('<option value="red-white" selected>', false)
        ->assertDontSee('type="radio" name="color_scheme"', false);

    actingWithTwoFactor($platformAdmin)->put('/plattform/fanclubs/nordkurve', [
        'name' => $this->fanclub->name, 'slug' => 'nordkurve', 'plan' => 'basic', 'size' => '500', 'color_scheme' => 'blue-white',
    ])->assertSessionHasNoErrors();

    expect($this->fanclub->fresh()->colorSchemeKey())->toBe('blue-white')
        ->and(AuditLog::where('action', 'fanclub.updated')->sole()->data)
        ->toBe(['color_scheme' => ['from' => 'red-white', 'to' => 'blue-white']]);

    actingWithTwoFactor($platformAdmin)->put('/plattform/fanclubs/nordkurve', [
        'name' => $this->fanclub->name, 'slug' => 'nordkurve', 'plan' => 'basic', 'size' => '500', 'color_scheme' => '#ff0000',
    ])->assertSessionHasErrors('color_scheme');
});

it('lets the fanclub admin choose the scheme in the settings, logged', function () {
    actingWithTwoFactor($this->admin)->get('/nordkurve/admin/einstellungen')
        ->assertOk()->assertSee('Farbschema');

    actingWithTwoFactor($this->admin)->put('/nordkurve/admin/einstellungen', [
        'categories' => [['name' => 'Stehplatz']],
        'color_scheme' => 'green-white',
    ])->assertSessionHasNoErrors();

    expect($this->fanclub->fresh()->colorSchemeKey())->toBe('green-white')
        ->and(AuditLog::where('action', 'settings.updated')->sole()->data['color_scheme'])
        ->toBe(['from' => 'red-white', 'to' => 'green-white']);

    // settings saved without the field keep the scheme
    actingWithTwoFactor($this->admin)->put('/nordkurve/admin/einstellungen', [
        'categories' => [['name' => 'Stehplatz']],
    ])->assertSessionHasNoErrors();
    expect($this->fanclub->fresh()->colorSchemeKey())->toBe('green-white');
});
