<?php

use App\Services\ArrivalReminderService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Console alerts are kept only as long as they're useful (Data Privacy Act):
// once read, they go after 90 days. Unread ones wait until someone reads them.
Artisan::command('notifications:prune-read', function () {
    $deleted = DatabaseNotification::query()
        ->whereNotNull('read_at')
        ->where('read_at', '<', now()->subDays(90))
        ->delete();

    $this->info("Deleted {$deleted} read ".Str::plural('notification', $deleted).' older than 90 days.');
})->purpose('Delete console alerts that were read more than 90 days ago');

Schedule::command('notifications:prune-read')->daily();

// Day-before arrival emails. Hourly, so a booking confirmed late in the day
// still gets its reminder; each booking is emailed once.
Artisan::command('bookings:send-arrival-reminders', function (ArrivalReminderService $reminders) {
    $sent = $reminders->sendDue();

    $this->info("Sent {$sent} arrival ".Str::plural('reminder', $sent).'.');
})->purpose('Email confirmed guests the day before they check in');

Schedule::command('bookings:send-arrival-reminders')->hourly();
