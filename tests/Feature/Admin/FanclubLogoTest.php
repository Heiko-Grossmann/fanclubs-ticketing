<?php

use App\Enums\FanclubStatus;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\User;
use App\Support\FanclubLogo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->fanclub = Fanclub::factory()->create(['name' => 'Nordkurve Süd']);
    $this->other = Fanclub::factory()->create();
    $this->admin = fanclubAdmin($this->fanclub);
    $this->otherAdmin = fanclubAdmin($this->other);
    $this->platformAdmin = User::factory()->platformAdmin()->withTwoFactor()->create();
    $this->url = "/{$this->fanclub->slug}/admin/einstellungen/logo";
});

function uploadLogo(User $user, string $url, ?UploadedFile $file = null, bool $rights = true)
{
    return actingWithTwoFactor($user)->from($url)->post($url, array_filter([
        'logo' => $file ?? UploadedFile::fake()->image('logo.png', 600, 300),
        'logo_rights' => $rights ? '1' : null,
    ]));
}

it('stores the logo re-encoded as PNG of at most 256 px and logs it', function () {
    uploadLogo($this->admin, $this->url)->assertSessionHasNoErrors();

    $version = FanclubLogo::version($this->fanclub->fresh());
    expect($version)->toMatch('/^[a-f0-9]{12}$/');

    $png = Storage::disk('local')->get(FanclubLogo::path($this->fanclub, $version));
    [$width, $height, $type] = getimagesizefromstring($png);
    expect([$width, $height, $type])->toBe([256, 128, IMAGETYPE_PNG]);

    $log = AuditLog::query()->where('action', 'settings.logo_updated')->sole();
    expect($log->fanclub_id)->toBe($this->fanclub->id)
        ->and($log->data)->toMatchArray(['version' => $version, 'rights_confirmed' => true]);
});

it('keeps small logos at their size and converts JPG', function () {
    uploadLogo($this->admin, $this->url, UploadedFile::fake()->image('logo.jpg', 100, 80))->assertSessionHasNoErrors();

    $png = Storage::disk('local')->get(FanclubLogo::path($this->fanclub, FanclubLogo::version($this->fanclub->fresh())));
    expect(array_slice(getimagesizefromstring($png), 0, 3))->toBe([100, 80, IMAGETYPE_PNG]);
});

it('requires the confirmation of the rights', function () {
    uploadLogo($this->admin, $this->url, rights: false)->assertSessionHasErrors('logo_rights');

    expect(FanclubLogo::version($this->fanclub->fresh()))->toBeNull()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('rejects SVG, other files, too large and too small images', function (UploadedFile $file) {
    uploadLogo($this->admin, $this->url, $file)->assertSessionHasErrors('logo');

    expect(FanclubLogo::version($this->fanclub->fresh()))->toBeNull();
})->with([
    'svg' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'text as png' => fn () => UploadedFile::fake()->createWithContent('logo.png', 'not an image'),
    'over 1 MB' => fn () => UploadedFile::fake()->image('logo.png', 400, 400)->size(1100),
    'too small' => fn () => UploadedFile::fake()->image('logo.png', 20, 20),
]);

it('replaces an older logo and deletes its file', function () {
    uploadLogo($this->admin, $this->url);
    $first = FanclubLogo::version($this->fanclub->fresh());
    uploadLogo($this->admin, $this->url, UploadedFile::fake()->image('neu.png', 300, 300));
    $second = FanclubLogo::version($this->fanclub->fresh());

    expect($second)->not->toBe($first)
        ->and(Storage::disk('local')->allFiles())->toBe([FanclubLogo::path($this->fanclub, $second)]);
});

it('shows the logo in the header and on the login page and serves it', function () {
    uploadLogo($this->admin, $this->url);
    $logoUrl = FanclubLogo::url($this->fanclub->fresh());

    $this->actingAs($this->admin)->get("/{$this->fanclub->slug}")->assertOk()->assertSee($logoUrl, false);

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->get("/{$this->fanclub->slug}/anmelden")->assertOk()
        ->assertSee($logoUrl, false)
        ->assertSee('alt="Logo Nordkurve Süd"', false);

    $this->get($logoUrl)->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
});

it('shows no logo when none is set', function () {
    $this->get("/{$this->fanclub->slug}/anmelden")->assertOk()->assertDontSee('/logo/', false);
});

it('serves no logo for a wrong version or via another fanclub', function () {
    uploadLogo($this->admin, $this->url);
    $version = FanclubLogo::version($this->fanclub->fresh());

    $this->get("/{$this->fanclub->slug}/logo/000000000000.png")->assertNotFound();
    $this->get("/{$this->other->slug}/logo/{$version}.png")->assertNotFound();
});

it('lets the admin remove the logo', function () {
    uploadLogo($this->admin, $this->url);

    actingWithTwoFactor($this->admin)->delete($this->url)->assertSessionHas('status', 'Logo entfernt.');

    expect(FanclubLogo::version($this->fanclub->fresh()))->toBeNull()
        ->and(Storage::disk('local')->allFiles())->toBe([])
        ->and(AuditLog::query()->where('action', 'settings.logo_removed')->count())->toBe(1);
});

it('allows only admins of the own fanclub to upload', function () {
    uploadLogo(member($this->fanclub), $this->url)->assertForbidden();
    uploadLogo($this->otherAdmin, $this->url)->assertForbidden();

    expect(FanclubLogo::version($this->fanclub->fresh()))->toBeNull();
});

it('lets the platform admin upload and remove the logo', function () {
    $url = "/plattform/fanclubs/{$this->fanclub->slug}/logo";

    uploadLogo($this->platformAdmin, $url)->assertSessionHasNoErrors();
    expect(FanclubLogo::version($this->fanclub->fresh()))->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'fanclub.logo_updated')->value('fanclub_id'))->toBe($this->fanclub->id);

    actingWithTwoFactor($this->platformAdmin)->delete($url);
    expect(FanclubLogo::version($this->fanclub->fresh()))->toBeNull();
});

it('deletes the logo files together with the fanclub', function () {
    uploadLogo($this->admin, $this->url);
    $this->fanclub->update(['status' => FanclubStatus::Suspended]);

    actingWithTwoFactor($this->platformAdmin)
        ->delete("/plattform/fanclubs/{$this->fanclub->slug}/endgueltig", ['confirm_name' => 'Nordkurve Süd'])
        ->assertRedirect('/plattform');

    expect(Storage::disk('local')->allFiles())->toBe([]);
});
