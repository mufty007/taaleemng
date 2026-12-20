<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Nightly copy of the database and uploaded files. The platform Health page reads
 * the newest db-*.sql.gz in the backup folder.
 */
#[Signature('taaleem:backup')]
#[Description('Back up the database and uploaded files, and drop copies older than 14 days')]
class Backup extends Command
{
    public function handle(): int
    {
        $directory = rtrim((string) config('taaleem.backup_path'), '/\\');
        File::ensureDirectoryExists($directory, 0700);

        $stamp = now()->format('Y-m-d-Hi');
        $sql = $directory.DIRECTORY_SEPARATOR.'db-'.$stamp.'.sql';
        $gzip = $sql.'.gz';

        $this->dumpDatabase($sql);
        $this->gzip($sql, $gzip);
        File::delete($sql);

        $files = $directory.DIRECTORY_SEPARATOR.'files-'.$stamp.'.zip';
        $this->zipStorage($files);

        $this->prune($directory);

        $this->info('Backup written: '.basename($gzip).' ('.$this->bytes((int) filesize($gzip)).').');

        return self::SUCCESS;
    }

    private function dumpDatabase(string $path): void
    {
        $connection = (string) config('database.default');
        $config = (array) config('database.connections.'.$connection);
        $driver = (string) ($config['driver'] ?? '');

        if (in_array($driver, ['mysql', 'mariadb'], true) && ($binary = $this->mysqldumpBinary()) !== null) {
            $process = new Process([
                $binary,
                '--single-transaction',
                '--quick',
                '--routines',
                '-h', (string) ($config['host'] ?? '127.0.0.1'),
                '-P', (string) ($config['port'] ?? '3306'),
                '-u', (string) ($config['username'] ?? 'root'),
                (string) ($config['database'] ?? ''),
            ], null, filled($config['password'] ?? null) ? ['MYSQL_PWD' => (string) $config['password']] : null);
            $process->setTimeout(300);
            $process->mustRun();
            File::put($path, $process->getOutput());

            return;
        }

        File::put($path, $this->phpDump());
    }

    private function mysqldumpBinary(): ?string
    {
        foreach (['mysqldump', 'mysqldump.exe', 'C:\\xampp\\mysql\\bin\\mysqldump.exe'] as $binary) {
            $process = new Process([$binary, '--version']);
            $process->run();

            if ($process->isSuccessful()) {
                return $binary;
            }
        }

        return null;
    }

    private function phpDump(): string
    {
        $sql = "-- Ta'aleem backup ".now()->toDateTimeString()."\nSET FOREIGN_KEY_CHECKS=0;\n";

        foreach (DB::select('SHOW TABLES') as $row) {
            $table = (string) array_values((array) $row)[0];
            $create = DB::select('SHOW CREATE TABLE `'.$table.'`');
            $sql .= 'DROP TABLE IF EXISTS `'.$table."`;\n".((array) $create[0])['Create Table'].";\n";

            foreach (DB::table($table)->cursor() as $record) {
                $values = collect((array) $record)->map(function (mixed $value): string {
                    if ($value === null) {
                        return 'NULL';
                    }

                    return DB::getPdo()->quote((string) $value);
                })->implode(', ');
                $sql .= 'INSERT INTO `'.$table.'` VALUES ('.$values.");\n";
            }
        }

        return $sql."SET FOREIGN_KEY_CHECKS=1;\n";
    }

    private function gzip(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = gzopen($target, 'wb9');

        if ($in === false || $out === false) {
            throw new \RuntimeException('Could not compress the database backup.');
        }

        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1024 * 512));
        }

        fclose($in);
        gzclose($out);
    }

    private function zipStorage(string $path): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not write the files backup.');
        }

        $root = storage_path('app');

        if (File::isDirectory($root)) {
            $backupRoot = realpath((string) config('taaleem.backup_path')) ?: null;

            foreach (File::allFiles($root) as $file) {
                if ($backupRoot !== null && str_starts_with($file->getPathname(), $backupRoot)) {
                    continue;
                }

                $zip->addFile($file->getPathname(), 'app/'.$file->getRelativePathname());
            }
        }

        $zip->close();
    }

    private function prune(string $directory): void
    {
        $cutoff = now()->subDays(14)->getTimestamp();

        foreach ([...File::glob($directory.DIRECTORY_SEPARATOR.'*.gz') ?: [], ...File::glob($directory.DIRECTORY_SEPARATOR.'*.zip') ?: []] as $file) {
            if (filemtime($file) < $cutoff) {
                File::delete($file);
            }
        }
    }

    private function bytes(int $bytes): string
    {
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($bytes < 1024) {
                return round($bytes, 1).' '.$unit;
            }

            $bytes /= 1024;
        }

        return round($bytes, 1).' TB';
    }
}
