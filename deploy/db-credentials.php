<?php

/*
 * Used by deploy/deploy.sh. Reads the default database connection exactly as the app does
 * (Laravel parses .env), so quoting, escapes and comments in .env cannot differ.
 *
 *   php deploy/db-credentials.php option-file   MariaDB client option file (stdout)
 *   php deploy/db-credentials.php database      database name
 */

use App\Support\MariaDbOptionFile;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connection = config('database.connections.'.config('database.default'));

// Explicit exit code: Laravel's exception handler would turn an exception into exit code 0 here.
switch ($argv[1] ?? '') {
    case 'option-file':
        echo MariaDbOptionFile::render($connection);
        break;
    case 'database':
        echo $connection['database'];
        break;
    default:
        fwrite(STDERR, "Usage: db-credentials.php option-file|database\n");
        exit(1);
}
