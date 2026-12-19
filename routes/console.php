<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('advanced-media:cleanup')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('downloads:cleanup')->everyFifteenMinutes()->withoutOverlapping();
