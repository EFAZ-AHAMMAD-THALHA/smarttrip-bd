<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Seat hold: release unpaid holds whose time has run out.
// Runs every minute with `php artisan schedule:work` (or a cron calling schedule:run).
Artisan::command('bookings:release-holds', function (\App\Services\SeatHoldService $holds) {
    $released = $holds->releaseExpired();
    $this->info("Released {$released} expired seat hold(s).");
})->purpose('Release seats from unpaid bookings whose hold has expired');

\Illuminate\Support\Facades\Schedule::command('bookings:release-holds')->everyMinute()->withoutOverlapping();
