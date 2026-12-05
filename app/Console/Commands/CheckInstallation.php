<?php

namespace App\Console\Commands;

use App\Support\Platform\Health;
use App\Support\Platform\Modules;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Run on the server after a deploy: is everything Ta'aleem needs in place and running?
 * Database, migrations, permissions, storage, queue worker, scheduler, Reverb, PDFs, email.
 * Exits with 1 if anything failed, so a deploy script can stop on it.
 */
#[Signature('taaleem:check')]
#[Description('Check that the database, queue, scheduler, Reverb, PDFs and email are working')]
class CheckInstallation extends Command
{
    public function handle(): int
    {
        $rows = [
            $this->database(),
            $this->migrations(),
            $this->permissions(),
            $this->storage(),
            ...Health::checks(),
        ];

        $this->table(['', 'Check', 'Detail'], array_map(fn (array $row) => [
            match ($row['status']) {
                'ok' => '<fg=green>✔</>',
                'warn' => '<fg=yellow>!</>',
                default => '<fg=red>✘</>',
            },
            $row['label'],
            wordwrap($row['detail'], 90),
        ], $rows));

        $failed = collect($rows)->where('status', 'fail')->count();
        $warned = collect($rows)->where('status', 'warn')->count();

        $failed > 0
            ? $this->error("{$failed} failed, {$warned} to look at.")
            : $this->info($warned > 0 ? "Working. {$warned} to look at." : 'Everything is working.');

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array{label: string, status: 'ok'|'warn'|'fail', detail: string}
     */
    private function database(): array
    {
        try {
            DB::select('select 1');

            return ['label' => 'Database', 'status' => 'ok', 'detail' => 'Connected to '.config('database.connections.'.config('database.default').'.database').'.'];
        } catch (Throwable $exception) {
            return ['label' => 'Database', 'status' => 'fail', 'detail' => 'Can’t connect: '.$exception->getMessage()];
        }
    }

    /**
     * @return array{label: string, status: 'ok'|'warn'|'fail', detail: string}
     */
    private function migrations(): array
    {
        try {
            Artisan::call('migrate:status', ['--pending' => true]);
            $pending = substr_count(Artisan::output(), 'Pending');

            return $pending === 0
                ? ['label' => 'Migrations', 'status' => 'ok', 'detail' => 'All run (payroll emails, discounts, parent messages included).']
                : ['label' => 'Migrations', 'status' => 'fail', 'detail' => "{$pending} not run yet: php artisan migrate --force"];
        } catch (Throwable $exception) {
            return ['label' => 'Migrations', 'status' => 'fail', 'detail' => $exception->getMessage()];
        }
    }

    /**
     * @return array{label: string, status: 'ok'|'warn'|'fail', detail: string}
     */
    private function permissions(): array
    {
        $exists = Schema::hasTable('permissions') && DB::table('permissions')->where('name', 'inbox.manage')->exists();

        return $exists
            ? ['label' => 'Roles', 'status' => 'ok', 'detail' => 'Up to date ('.count(Modules::ALL).' modules).']
            : ['label' => 'Roles', 'status' => 'fail', 'detail' => 'New permissions are missing: php artisan taaleem:sync-roles'];
    }

    /**
     * @return array{label: string, status: 'ok'|'warn'|'fail', detail: string}
     */
    private function storage(): array
    {
        $paths = [storage_path('app'), storage_path('framework/cache'), storage_path('logs'), sys_get_temp_dir()];
        $blocked = array_filter($paths, fn (string $path) => ! is_writable($path));

        return $blocked === []
            ? ['label' => 'Storage', 'status' => 'ok', 'detail' => 'Writable (uploads, logs, PDF temp files).']
            : ['label' => 'Storage', 'status' => 'fail', 'detail' => 'Not writable by '.get_current_user().': '.implode(', ', $blocked)];
    }
}
