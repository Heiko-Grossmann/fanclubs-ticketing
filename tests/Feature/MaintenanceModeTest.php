<?php

afterEach(function () {
    $this->artisan('up');
});

it('shows a German maintenance page during deploys, as deploy.sh renders it', function () {
    $this->artisan('down', ['--render' => 'errors::503', '--retry' => 15])->assertSuccessful();

    $this->get('/impressum')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '15')
        ->assertSee('Wir spielen gerade eine neue Version ein')
        ->assertSee('http-equiv="refresh"', false)
        ->assertDontSee('/build/', false);

    $this->artisan('up')->assertSuccessful();
    $this->get('/impressum')->assertOk();
});

it('keeps deploy.sh switching maintenance mode only for pending migrations', function () {
    $script = file_get_contents(base_path('deploy/deploy.sh'));

    expect($script)->toContain('migrate:status --pending')
        ->toContain('artisan down --render="errors::503" --retry=15')
        ->toContain('/artisan" up');

    // down before migrate, up after the symlink switch
    expect(strpos($script, 'artisan down'))->toBeLessThan(strpos($script, 'artisan migrate --force'))
        ->and(strpos($script, '/artisan" up'))->toBeGreaterThan(strpos($script, 'mv -Tf'));
});
