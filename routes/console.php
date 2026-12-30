<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('attendance:close-missing-exits')->dailyAt('16:30')->withoutOverlapping();
Schedule::command('attendance:generate-insights')->dailyAt('18:00')->withoutOverlapping();
Schedule::command('attendance:generate-insights')->dailyAt('07:00')->withoutOverlapping();
Schedule::command('attendance:send-school-announcements')->everyMinute()->withoutOverlapping();
Schedule::command('devices:monitor')->everyMinute()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
