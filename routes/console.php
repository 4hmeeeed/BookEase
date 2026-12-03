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
// once read, they go after 90 days; one nobody has read in a year goes too.
// Runs from the scheduler (cron: php artisan schedule:run every minute) or,
// on hosts without cron, from the first visit of the day
// (BOOKEASE_CLEANUP_ON_REQUESTS=true, see RunDailyCleanup).
Artisan::command('notifications:prune-read', function () {
    $read = DatabaseNotification::query()
        ->whereNotNull('read_at')
        ->where('read_at', '<', now()->subDays(90))
        ->delete();

    $unread = DatabaseNotification::query()
        ->whereNull('read_at')
        ->where('created_at', '<', now()->subYear())
        ->delete();

    $this->info("Deleted {$read} read ".Str::plural('notification', $read)." older than 90 days and {$unread} unread older than a year.");
})->purpose('Delete console alerts read more than 90 days ago, or left unread for a year');

Schedule::command('notifications:prune-read')->daily();

// Day-before arrival emails. Hourly, so a booking confirmed late in the day
// still gets its reminder; each booking is emailed once.
Artisan::command('bookings:send-arrival-reminders', function (ArrivalReminderService $reminders) {
    $sent = $reminders->sendDue();

    $this->info("Sent {$sent} arrival ".Str::plural('reminder', $sent).'.');
})->purpose('Email confirmed guests the day before they check in');

Schedule::command('bookings:send-arrival-reminders')->hourly();
