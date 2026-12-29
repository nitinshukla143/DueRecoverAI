<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Throwable;

#[Signature('app:backup-database')]
class BackupDatabase extends Command
{
    protected $description = 'Create a compressed, certificate-encrypted MySQL snapshot';

    public function handle(): int
    {
        $settings = config('operations.backups');
        if (! $settings['enabled']) {
            $this->warn('Database backups are disabled.');

            return self::FAILURE;
        }
        $options = $settings['credentials'];
        $cert = $settings['certificate'];
        $directory = realpath((string) $settings['directory']);
        $database = DB::getDatabaseName();
        if (DB::getDriverName() !== 'mysql' || ! preg_match('/^[A-Za-z0-9_][A-Za-z0-9_-]*$/D', $database) ||
            ! filled($options) || ! is_file($options) || ! is_readable($options) || (fileperms($options) & 0077) !== 0 ||
            ! filled($cert) || ! is_file($cert) || ! is_readable($cert) ||
            ! filled($settings['directory']) || ! $directory || ! is_dir($directory) || ! is_writable($directory) ||
            str_starts_with($directory.'/', realpath(public_path()).'/') || (fileperms($directory) & 0077) !== 0) {
            $this->error('Verify the MySQL connection, private client settings, recipient certificate and private output directory.');

            return self::FAILURE;
        }
        $file = $directory.'/duerecover-'.now('UTC')->format('Ymd-His').'-'.Str::uuid().'.sql.gz.cms';
        $partial = $file.'.partial';
        $script = <<<'BASH'
set -euo pipefail
umask 077
mysqldump --defaults-file="$1" --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF --hex-blob "$2" | gzip -c | openssl cms -encrypt -binary -stream -aes-256-gcm -outform DER -out "$3" "$4"
BASH;
        try {
            $process = new Process(['/bin/bash', '-c', $script, 'backup', realpath($options), $database, $partial, realpath($cert)]);
            $process->setTimeout(5400)->disableOutput()->run();
            if (! $process->isSuccessful() || ! is_file($partial) || filesize($partial) === 0 || ! rename($partial, $file)) {
                throw new \RuntimeException('Snapshot failed.');
            }
            cache()->put('operations:backup', now()->timestamp, now()->addDays(3));
            $this->info('Encrypted snapshot created: '.basename($file));

            return self::SUCCESS;
        } catch (Throwable) {
            Log::error('Database snapshot failed. Check client permissions, binaries and storage.');
            $this->error('Database snapshot failed. Check client permissions, binaries and storage.');

            return self::FAILURE;
        } finally {
            if (is_file($partial)) {
                unlink($partial);
            }
        }
    }
}
