<?php

use Illuminate\Support\Facades\Process;

it('reads the database credentials for the deploy dump through Laravel', function () {
    $script = base_path('deploy/db-credentials.php');
    $connection = config('database.connections.'.config('database.default'));

    $file = Process::run([PHP_BINARY, $script, 'option-file'])->throw()->output();
    $database = Process::run([PHP_BINARY, $script, 'database'])->throw()->output();

    expect($file)->toStartWith("[client]\n")
        ->toContain('user="'.$connection['username'].'"')
        ->and($database)->toBe($connection['database']);

    expect(Process::run([PHP_BINARY, $script, 'nonsense'])->failed())->toBeTrue();
});
