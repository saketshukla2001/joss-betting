<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('cricket:markets')->everyMinute()->withoutOverlapping();
Schedule::command('cricket:api-sync')->everyMinute()->withoutOverlapping();
// Quota-gated: the command refuses to run more often than CRICKETLIVEAPI_POLL_SECONDS.
Schedule::command('cricket:live-api-sync')->everyTwoMinutes()->withoutOverlapping();
