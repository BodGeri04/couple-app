<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs the standard Laravel cron entry: * * * * * php artisan schedule:run
Schedule::command('letters:deliver')->everyMinute()->withoutOverlapping();
Schedule::command('checkins:remind')->hourly()->withoutOverlapping();
