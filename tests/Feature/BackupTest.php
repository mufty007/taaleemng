<?php

use App\Support\Platform\Health;
use Illuminate\Support\Facades\File;

it('writes a nightly backup the Health page can show', function () {
    $directory = storage_path('framework/testing/backups-'.uniqid());
    config(['taaleem.backup_path' => $directory]);

    $this->artisan('taaleem:backup')->assertSuccessful();

    $latest = Health::latestBackup();

    expect($latest)->not->toBeNull()
        ->and(Health::backups()['status'])->toBe('ok')
        ->and(Health::backups()['detail'])->toContain('Last backup')
        ->and(Health::backups()['detail'])->not->toContain($directory);

    File::deleteDirectory($directory);
});

it('shows Problem when no backup ran in the last 26 hours', function () {
    $directory = storage_path('framework/testing/backups-'.uniqid());
    config(['taaleem.backup_path' => $directory]);
    File::ensureDirectoryExists($directory);
    $file = $directory.'/db-old.sql.gz';
    File::put($file, 'old');
    touch($file, now()->subHours(27)->getTimestamp());

    expect(Health::backups()['status'])->toBe('fail')
        ->and(Health::backups()['detail'])->toContain('No backup ran in the last 26 hours');

    File::deleteDirectory($directory);
});
