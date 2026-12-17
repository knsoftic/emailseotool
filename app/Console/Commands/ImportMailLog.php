<?php

namespace App\Console\Commands;

use App\Services\Mail\MailLogImporter;
use App\Services\Mail\MailServerException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Reads new Postfix log lines into email_logs (scheduled every minute).
 */
class ImportMailLog extends Command
{
    protected $signature = 'mail:import-log {--file= : Log file to read (default: MAIL_LOG_FILE)}';

    protected $description = 'Record sent / received / bounced emails from the Postfix log';

    public function handle(MailLogImporter $importer): int
    {
        $file = $this->option('file') ?: config('mailserver.log_file');

        if (blank($file)) {
            $this->info('MAIL_LOG_FILE is not set: nothing to import.');

            return self::SUCCESS;
        }

        try {
            $stats = $importer->import($file);
        } catch (MailServerException $e) {
            Cache::forever(MailLogImporter::LAST_RUN_KEY, ['at' => now()->toIso8601String(), 'error' => $e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        Cache::forever(MailLogImporter::LAST_RUN_KEY, ['at' => now()->toIso8601String(), 'error' => null] + $stats);
        $this->info("Read {$stats['lines']} lines, {$stats['logs']} email log rows written.");

        return self::SUCCESS;
    }
}
