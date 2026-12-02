<?php

use App\Support\MariaDbOptionFile;

it('quotes and escapes option values for MariaDB', function () {
    expect(MariaDbOptionFile::quote('plain'))->toBe('"plain"')
        ->and(MariaDbOptionFile::quote('a"b\\c$d#e\'f'))->toBe('"a\\"b\\\\c$d#e\'f"')
        ->and(MariaDbOptionFile::quote("x\ny"))->toBe('"x\\ny"');
});

it('renders a client section and skips empty values', function () {
    expect(MariaDbOptionFile::render(['host' => 'localhost', 'port' => 3306, 'username' => 'fct', 'password' => 'p"w']))
        ->toBe("[client]\nhost=\"localhost\"\nport=\"3306\"\nuser=\"fct\"\npassword=\"p\\\"w\"\n")
        ->and(MariaDbOptionFile::render(['host' => 'localhost', 'username' => 'fct', 'password' => '']))
        ->toBe("[client]\nhost=\"localhost\"\nuser=\"fct\"\n");
});
