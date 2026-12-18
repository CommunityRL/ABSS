<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\UsesMysqlClient;
use App\Support\BackupArchive;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * NFR-10 / TC-I21: restore an encrypted backup into a database and verify row counts.
 * Restoring over the live application database needs --force, to prevent accidental data loss.
 */
class RestoreDatabase extends Command
{
    use UsesMysqlClient;

    protected $signature = 'abss:restore
        {file : Path to an abss-*.sql.enc backup}
        {--database= : Target database (created if missing); default: <app database>_restore}
        {--force : Allow restoring over the live application database}';

    protected $description = 'Decrypt a backup into a database and verify it against the backup manifest';

    public function handle(): int
    {
        $config = config('database.connections.mysql');
        $target = $this->option('database') ?: $config['database'].'_restore';

        if (! preg_match('/^[A-Za-z0-9_]+$/', $target)) {
            $this->error('Database name may contain only letters, digits and underscores.');

            return self::FAILURE;
        }
        if ($target === $config['database'] && ! $this->option('force')) {
            $this->error("Refusing to overwrite the live database '$target' without --force.");

            return self::FAILURE;
        }

        [$manifest, $sql] = BackupArchive::open(file_get_contents($this->argument('file')), config('backup.key'));
        $this->line("Backup of '{$manifest['database']}' taken {$manifest['created_at_utc']}");

        // $target is validated above, so interpolating it into the statement is safe.
        DB::statement("CREATE DATABASE IF NOT EXISTS `$target` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->runMysqlClient(config('backup.mysql'), ['--default-character-set=utf8mb4', $target], $sql);

        return $this->verify($config, $target, $manifest['counts']) ? self::SUCCESS : self::FAILURE;
    }

    /** Compares every table's row count in the restored database with the manifest. */
    private function verify(array $config, string $target, array $expected): bool
    {
        config(['database.connections.abss_restore' => array_merge($config, ['database' => $target])]);
        $restored = DB::connection('abss_restore');

        $rows = [];
        $ok = true;
        foreach ($expected as $table => $count) {
            $actual = $restored->table($table)->count();
            $ok = $ok && $actual === $count;
            $rows[] = [$table, $count, $actual, $actual === $count ? 'OK' : 'MISMATCH'];
        }
        DB::purge('abss_restore');

        $this->table(['Table', 'Expected', 'Restored', ''], $rows);
        $ok ? $this->info("Restore into '$target' verified.") : $this->error("Restore into '$target' does NOT match the backup.");

        return $ok;
    }
}
