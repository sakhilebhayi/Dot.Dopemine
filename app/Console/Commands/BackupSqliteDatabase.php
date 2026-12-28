<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use SQLite3;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Nightly copy of the production database, same shape as Dot.Central's
 * central:backup-database. On SQLite the online backup API gives a consistent
 * copy even with writers active; on MariaDB and MySQL it is the server's own
 * dump (scripts/deploy/mariadb-copy.php). The newest N dated copies are kept. The copy lands in
 * storage/backups, outside the web root; copying it off the host is a
 * separate step (see the deploy README).
 */
class BackupSqliteDatabase extends Command
{
    protected $signature = 'dopemine:backup-database {--keep=14 : How many dated copies to keep}';

    protected $description = 'Copy the database to storage/backups, keeping the newest N copies. Fails when there is no copy.';

    public function handle(): int
    {
        $connection = (array) config('database.connections.'.config('database.default'));
        $driver = $connection['driver'] ?? '';
        $source = (string) ($connection['database'] ?? '');

        if ($driver === 'sqlite' && $source === ':memory:') {
            $this->warn('The database is only in memory; nothing to back up.');

            return self::SUCCESS;
        }

        // A deploy goes ahead on this command's word, so "no copy" is never a success.
        if (! in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
            $this->error("There is no copy method for the database driver [{$driver}].");

            return self::FAILURE;
        }

        if ($driver === 'sqlite' && ! is_file($source)) {
            $this->error("No SQLite file at {$source}: there is NO copy.");

            return self::FAILURE;
        }

        $directory = storage_path('backups');

        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            $this->error("Cannot create {$directory}.");

            return self::FAILURE;
        }

        $target = $directory.'/dopemine-'.now()->format('Y-m-d-His').($driver === 'sqlite' ? '.sqlite' : '.sql.gz');

        if ($driver !== 'sqlite') {
            if (($problem = $this->copyMariaDb($connection, $target)) !== null) {
                $this->error("There is NO copy: {$problem}");

                return self::FAILURE;
            }
        } elseif (class_exists(SQLite3::class)) {
            $from = new SQLite3($source, SQLITE3_OPEN_READONLY);
            $to = new SQLite3($target);
            $copied = $from->backup($to);
            $to->close();
            $from->close();

            if (! $copied) {
                $this->error('SQLite backup API reported failure.');

                return self::FAILURE;
            }
        } elseif (! copy($source, $target)) {
            $this->error("Could not copy {$source} to {$target}.");

            return self::FAILURE;
        }

        $this->prune($directory, max(1, (int) $this->option('keep')));

        $this->info('Backup written to '.$target.' ('.number_format((float) filesize($target)).' bytes)');

        return self::SUCCESS;
    }

    /**
     * The server's own dump, read back to the end and with every table in it, or no file at all.
     *
     * @param  array<string, mixed>  $connection
     * @return string|null what went wrong
     */
    private function copyMariaDb(array $connection, string $target): ?string
    {
        $process = new Process([(new PhpExecutableFinder)->find() ?: 'php', base_path('scripts/deploy/mariadb-copy.php')], base_path(), [
            'DEPLOY_PATH' => base_path(),
            'OUT' => $target.'.part',
            'DB_CONNECTION' => 'mariadb',
            'DB_DATABASE' => (string) ($connection['database'] ?? ''),
            'DB_USERNAME' => (string) ($connection['username'] ?? ''),
            'DB_PASSWORD' => (string) ($connection['password'] ?? ''),
            'DB_HOST' => (string) ($connection['host'] ?? ''),
            'DB_PORT' => (string) ($connection['port'] ?? ''),
            'DB_SOCKET' => (string) ($connection['unix_socket'] ?? ''),
        ]);
        $process->setTimeout(600);

        if ($process->run() !== 0) {
            return trim($process->getErrorOutput()) ?: 'the copy could not be made';
        }

        // A whole copy only gets its name now, so a failed one can never take the place of an earlier good one.
        return rename($target.'.part', $target) ? null : 'the copy could not be given its name';
    }

    private function prune(string $directory, int $keep): void
    {
        $files = array_merge(glob($directory.'/dopemine-*.sqlite') ?: [], glob($directory.'/dopemine-*.sql.gz') ?: []);
        rsort($files);

        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
        }
    }
}
