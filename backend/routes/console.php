<?php

declare(strict_types=1);

use App\Console\Commands\IngestMedia;
use App\Console\Commands\SweepCache;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Schedule (`php artisan schedule:run`, every minute from cron)
|--------------------------------------------------------------------------
|
| Times are in app.schedule_timezone (GALLERY_SCHEDULE_TIMEZONE), set to the
| droplet's own so the ingest runs at its midnight.
|
*/

// The files dropped into the media folder during the day. A run that takes
// past the next midnight isn't started twice.
Schedule::command(IngestMedia::class)->dailyAt('00:00')->withoutOverlapping();

// The cache's entries live a minute or so, and only this takes them off the disk.
Schedule::command(SweepCache::class)->everyTenMinutes()->withoutOverlapping();
