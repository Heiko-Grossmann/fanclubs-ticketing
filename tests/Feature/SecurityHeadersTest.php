<?php

use App\Http\Middleware\SecurityHeaders;
use App\Models\Fanclub;
use App\Models\Trip;

function assertSecurityHeaders($response): void
{
    foreach (SecurityHeaders::HEADERS as $name => $value) {
        $response->assertHeader($name, $value);
    }
}

it('sends security headers on public pages', function () {
    $response = $this->get('/impressum')->assertOk();

    assertSecurityHeaders($response);
    expect($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'");
});

it('sends security headers on error pages outside any route', function () {
    assertSecurityHeaders($this->get('/gibt-es-nicht/auch-nicht/wirklich')->assertNotFound());
});

it('sends security headers on admin pages and CSV downloads', function () {
    $fanclub = Fanclub::factory()->create();
    $admin = fanclubAdmin($fanclub);
    $trip = Trip::factory()->for($fanclub)->inMemberPhase()->withCategories([['Stehplatz', 5, 1800]])->create();

    assertSecurityHeaders(actingWithTwoFactor($admin)->get("/{$fanclub->slug}/admin")->assertOk());
    assertSecurityHeaders(actingWithTwoFactor($admin)->get("/{$fanclub->slug}/admin/fahrten/{$trip->id}/export/bus")->assertOk());
});

it('sends HSTS only in production over HTTPS', function () {
    $this->get('https://localhost/impressum')->assertHeaderMissing('Strict-Transport-Security');

    app()->detectEnvironment(fn () => 'production');

    $this->get('http://localhost/impressum')->assertHeaderMissing('Strict-Transport-Security');
    $this->get('https://localhost/impressum')->assertHeader('Strict-Transport-Security', SecurityHeaders::HSTS);
});
