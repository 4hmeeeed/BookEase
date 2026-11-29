<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Notifications\ArrivalReminder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Emails each confirmed guest once, the day before check-in. Safe to run as
 * often as you like: a booking is marked once its reminder goes out, and a
 * failed send is retried on the next run.
 */
class ArrivalReminderService
{
    /** @return int how many reminders went out */
    public function sendDue(): int
    {
        $tomorrow = CarbonImmutable::today()->addDay()->toDateString();
        $sent = 0;

        Booking::query()
            ->where('status', BookingStatus::Confirmed)
            ->where('check_in', $tomorrow)
            ->whereNull('reminder_sent_at')
            ->with(['user', 'cottage'])
            ->each(function (Booking $booking) use (&$sent) {
                if (! $booking->user?->email) {
                    return;
                }

                try {
                    $booking->user->notify(new ArrivalReminder($booking));
                } catch (Throwable $e) {
                    Log::error('Could not send the arrival reminder', ['booking' => $booking->reference_code, 'error' => $e->getMessage()]);

                    return;
                }

                $booking->forceFill(['reminder_sent_at' => now()])->save();
                $sent++;
            });

        return $sent;
    }
}
