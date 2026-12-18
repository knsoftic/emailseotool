<?php

namespace App\Console\Commands;

use App\Services\Marketing\CampaignSender;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Sends the campaign emails that are due (scheduled every minute).
 */
class SendCampaigns extends Command
{
    protected $signature = 'campaigns:send {--seconds=50 : Stop starting new campaigns after this many seconds}';

    protected $description = 'Send the next emails of running campaigns, at each campaign\'s speed';

    /** When this last ran: shows that the server's scheduler (cron) works. */
    public const LAST_RUN_KEY = 'campaigns.last_run';

    public function handle(CampaignSender $sender): int
    {
        Cache::put(self::LAST_RUN_KEY, now()->toIso8601String(), now()->addDays(2));
        $stats = $sender->run(max(5, (int) $this->option('seconds')));
        $this->info("Campaigns: {$stats['campaigns']}, emails sent: {$stats['sent']}, failed: {$stats['failed']}.");

        return self::SUCCESS;
    }

    /** The scheduler ran this command in the last few minutes. */
    public static function schedulerRuns(int $minutes = 10): bool
    {
        $last = Cache::get(self::LAST_RUN_KEY);

        return is_string($last) && now()->diffInMinutes($last, true) <= $minutes;
    }
}
