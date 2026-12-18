<?php

namespace App\Console\Commands;

use App\Services\Marketing\CampaignTracker;
use Illuminate\Console\Command;

/**
 * Marks campaign emails delivered, bounced or replied (scheduled every 5 minutes).
 */
class TrackCampaigns extends Command
{
    protected $signature = 'campaigns:track';

    protected $description = 'Find delivered, bounced and replied campaign emails';

    public function handle(CampaignTracker $tracker): int
    {
        $stats = $tracker->run();
        $this->info("Delivered: {$stats['delivered']}, not delivered: {$stats['failed']}, replied: {$stats['replied']}.");

        return self::SUCCESS;
    }
}
