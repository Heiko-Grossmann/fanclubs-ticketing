<?php

use Illuminate\Support\Facades\DB;

it('returns a successful response for the start page', function () {
    $this->get('/')->assertOk();
});

it('runs tests against MariaDB like the server, not SQLite', function () {
    expect(DB::connection()->getDriverName())->toBe('mariadb')
        ->and(DB::connection()->getDatabaseName())->toBe('testing');
});

it('uses German locale and Berlin timezone', function () {
    expect(config('app.locale'))->toBe('de')
        ->and(config('app.timezone'))->toBe('Europe/Berlin');
});
