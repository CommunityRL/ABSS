<?php

namespace App\Console\Commands\Concerns;

use Symfony\Component\Process\Process;

/**
 * Runs mysql/mysqldump with credentials in a temporary options file, never on the
 * command line, where other users could read them from the process list.
 */
trait UsesMysqlClient
{
    /** @param  list<string>  $arguments  arguments after the credentials option */
    private function runMysqlClient(string $binary, array $arguments, ?string $input = null): string
    {
        $config = config('database.connections.mysql');
        $quote = fn ($value) => '"'.addcslashes((string) $value, '"\\').'"';

        $options = tempnam(sys_get_temp_dir(), 'abss');
        file_put_contents($options, "[client]\nuser={$quote($config['username'])}\npassword={$quote($config['password'])}\nhost={$quote($config['host'])}\nport={$config['port']}\n");

        try {
            $process = new Process([$binary, "--defaults-extra-file=$options", ...$arguments], timeout: 600);
            $process->setInput($input)->mustRun();

            return $process->getOutput();
        } finally {
            @unlink($options);
        }
    }
}
