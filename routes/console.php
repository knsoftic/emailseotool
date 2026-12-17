<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs the cron entry from docs/INSTALLATION.md: * * * * * php artisan schedule:run
Schedule::command('domains:check-dns')->dailyAt('03:00')->withoutOverlapping();
