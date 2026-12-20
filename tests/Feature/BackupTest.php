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
