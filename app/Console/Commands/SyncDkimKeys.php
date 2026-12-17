<?php

namespace App\Console\Commands;

use App\Services\Mail\DkimKeyStore;
use App\Services\Mail\MailServerException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Writes the domains' DKIM keys for Rspamd (scheduled every minute, so a new
 * domain signs its mail within a minute).
 */
class SyncDkimKeys extends Command
{
    protected $signature = 'mail:sync-dkim';

    protected $description = 'Write DKIM private keys of all domains for Rspamd';

    public function handle(DkimKeyStore $store): int
    {
        if (! $store->enabled()) {
            $this->info('MAIL_DKIM_KEY_PATH is not set: nothing to write.');

            return self::SUCCESS;
        }

        try {
            $stats = $store->sync();
        } catch (MailServerException $e) {
            Cache::forever(DkimKeyStore::LAST_RUN_KEY, ['at' => now()->toIso8601String(), 'error' => $e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("DKIM keys: {$stats['written']} written, {$stats['unchanged']} unchanged, {$stats['removed']} removed.");

        return self::SUCCESS;
    }
}
