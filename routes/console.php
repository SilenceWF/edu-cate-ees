<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Nightly Microsoft 365 roster sync (does nothing until it is switched on in Admin → Settings).
// Needs `php artisan schedule:run` every minute (cron / Task Scheduler), or schedule `entra:sync` directly.
Schedule::command('entra:sync')->dailyAt('02:15')->withoutOverlapping();
