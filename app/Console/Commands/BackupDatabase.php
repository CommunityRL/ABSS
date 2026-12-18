<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\UsesMysqlClient;
use App\Support\BackupArchive;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * NFR-10: encrypted MySQL backup with retention. Scheduled daily in routes/console.php.
 */
class BackupDatabase extends Command
{
    use UsesMysqlClient;

    protected $signature = 'abss:backup';

    protected $description = 'Write an encrypted backup of the application database and prune old backups';

    public function handle(): int
    {
        $config = config('database.connections.mysql');
        $directory = config('backup.path');
        File::ensureDirectoryExists($directory);

        // Row counts for restore verification. They are read just before the dump, so on a
        // busy system a later mismatch may be a timing difference: then re-run the backup.
        $manifest = [
            'database' => $config['database'],
            'created_at_utc' => now('UTC')->toIso8601String(),
            'counts' => $this->rowCounts(),
        ];

        $sql = $this->dump($config);
        $file = $directory.DIRECTORY_SEPARATOR.'abss-'.now('UTC')->format('Ymd-His').'.sql.enc';
        File::put($file, BackupArchive::seal($manifest, $sql, config('backup.key')));

        $this->info("Backup written: $file (".number_format(filesize($file)).' bytes)');
        $this->prune($directory);

        return self::SUCCESS;
    }

    /** @return array<string, int> */
    private function rowCounts(): array
    {
        return collect(DB::select('SHOW TABLES'))
            ->map(fn ($row) => array_values((array) $row)[0])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])
            ->all();
    }

    private function dump(array $config): string
    {
        return $this->runMysqlClient(config('backup.mysqldump'), [
            '--single-transaction',   // consistent InnoDB snapshot without locking writers
            '--no-tablespaces',
            '--default-character-set=utf8mb4',
            '--hex-blob',
            $config['database'],
        ]);
    }

    private function prune(string $directory): void
    {
        $cutoff = now()->subDays(config('backup.keep_days'))->getTimestamp();

        foreach (File::glob($directory.DIRECTORY_SEPARATOR.'abss-*.sql.enc') as $old) {
            if (filemtime($old) < $cutoff) {
                File::delete($old);
                $this->line('Pruned '.basename($old));
            }
        }
    }
}
