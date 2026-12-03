<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->backups = storage_path('framework/testing/deploy-backups-'.uniqid());
    File::ensureDirectoryExists($this->backups);
    config(['platform.deploy_backups.path' => $this->backups, 'platform.deploy_backups.days' => 30]);
});

afterEach(function () {
    File::deleteDirectory($this->backups);
});

function deployDump(string $directory, string $name, int $ageDays): string
{
    $path = $directory.'/'.$name;
    file_put_contents($path, 'dump');
    touch($path, now()->subDays($ageDays)->getTimestamp());

    return $path;
}

it('deletes deploy dumps older than 30 days, including the newest one', function () {
    $old = deployDump($this->backups, '20260801-120000-before-20260801-115900-abc1234.sql.gz', 40);
    $newestButOld = deployDump($this->backups, '20260901-120000-before-20260901-115900-def5678.sql.gz', 31);
    $recent = deployDump($this->backups, '20261201-120000-before-20261201-115900-0a1b2c3.sql.gz', 2);

    $this->artisan('app:apply-retention')
        ->expectsOutputToContain('2 alte Deploy-Dumps gelöscht')
        ->assertSuccessful();

    expect(file_exists($old))->toBeFalse()
        ->and(file_exists($newestButOld))->toBeFalse()
        ->and(file_exists($recent))->toBeTrue();
});

it('leaves other files in the backup directory alone', function () {
    $other = deployDump($this->backups, 'manual-copy.sql', 100);
    $notGzipped = deployDump($this->backups, '20260801-120000-before-x.sql', 100);

    $this->artisan('app:apply-retention')->assertSuccessful();

    expect(file_exists($other))->toBeTrue()
        ->and(file_exists($notGzipped))->toBeTrue();
});

it('does nothing when the backup directory does not exist', function () {
    config(['platform.deploy_backups.path' => $this->backups.'/missing']);

    $this->artisan('app:apply-retention')
        ->expectsOutputToContain('0 alte Deploy-Dumps gelöscht')
        ->assertSuccessful();
});

it('points to shared/backups next to the releases by default', function () {
    // base_path() is <DEPLOY_PATH>/releases/<name> on the server
    $config = require base_path('config/platform.php');

    expect($config['deploy_backups']['path'])->toBe(dirname(base_path(), 2).'/shared/backups')
        ->and($config['deploy_backups']['days'])->toBe(30);
});
