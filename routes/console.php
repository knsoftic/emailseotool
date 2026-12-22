<?php

use App\Models\PageView;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs the cron entry from docs/INSTALLATION.md: * * * * * php artisan schedule:run
Schedule::command('domains:check-dns')->dailyAt('03:00')->withoutOverlapping();

// Live mail server (deploy/mailserver-install.sh). Each command does nothing until
// its .env settings exist; they must run as the web user (www), not root.
Schedule::command('mail:import-log')->everyMinute()->withoutOverlapping(10);
Schedule::command('mail:sync-dkim')->everyMinute()->withoutOverlapping(10);
Schedule::command('mail:sync-usage')->everyFiveMinutes()->withoutOverlapping(15);

// Email campaigns: the next emails every minute, then delivery and reply checks.
Schedule::command('campaigns:send')->everyMinute()->withoutOverlapping(10);
Schedule::command('campaigns:track')->everyFiveMinutes()->withoutOverlapping(15);

// Screen time older than screentime.keep_days (180 by default) is deleted.
Schedule::command('model:prune', ['--model' => [PageView::class]])->dailyAt('03:30')->withoutOverlapping();
