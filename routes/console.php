<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('mazseh:purge-expired-documents')->dailyAt('02:00');
Schedule::command('mazseh:process-inactive-users')->dailyAt('02:30');
Schedule::command('mazseh:expire-unpaid-orders')->everyFifteenMinutes();
