<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Lets the platform Health page see that cron is running the scheduler.
Schedule::command('taaleem:heartbeat')->everyMinute();

// Nightly database and files backup. Health shows the newest copy.
Schedule::command('taaleem:backup')->dailyAt('02:30')->timezone('Africa/Lagos')->withoutOverlapping()->onOneServer();

// Confirm waiting Paystack fee payments, or close them after 24 hours.
Schedule::command('taaleem:settle-pending-payments')->hourly()->withoutOverlapping()->onOneServer();

// Bill schools for their next term or year before their paid time ends.
Schedule::command('taaleem:renew-subscriptions')->dailyAt('08:00')->timezone('Africa/Lagos')->withoutOverlapping()->onOneServer();
