<?php

namespace App\Console\Commands;

use App\Services\Mail\DoveadmClient;
use App\Services\Mail\MailboxUsageSync;
use App\Services\Mail\MailServerException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Copies mailbox sizes and inbox / unread counts from Dovecot (scheduled every 5 minutes).
 */
class SyncMailboxUsage extends Command
{
    protected $signature = 'mail:sync-usage';

    protected $description = 'Update mailbox storage use and inbox counts from Dovecot';

    public function handle(DoveadmClient $doveadm, MailboxUsageSync $sync): int
    {
        if (! $doveadm->configured()) {
            $this->info('DOVEADM_API_URL / DOVEADM_API_KEY are not set: nothing to sync.');

            return self::SUCCESS;
        }

        try {
            $result = $sync->sync();
        } catch (MailServerException $e) {
            Cache::forever(MailboxUsageSync::LAST_RUN_KEY, ['at' => now()->toIso8601String(), 'error' => $e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Synced {$result['synced']} mailboxes.");
        foreach ($result['failed'] as $failed) {
            $this->warn("Not synced: {$failed}");
        }

        return self::SUCCESS;
    }
}
