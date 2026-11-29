<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Support\Money;
use App\Support\StayTimes;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The day before arrival: when to come, what is still owed, and where the
 * resort is, so guests don't have to message the resort to ask.
 */
class ArrivalReminder extends Notification
{
    use Queueable;

    public function __construct(public readonly Booking $booking) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;

        $mail = (new MailMessage)
            ->subject("See you tomorrow · Reservation {$b->reference_code} · Labnasan Resort")
            ->greeting("Hello {$notifiable->name},")
            ->line("Your stay at {$b->cottage->name} starts tomorrow, {$b->check_in->format('l, F j')}, and ends {$b->check_out->format('l, F j')}.")
            ->line('Check-in is from '.StayTimes::checkIn().' and check-out is by '.StayTimes::checkOut().'. Please bring your reference code: '.$b->reference_code.'.');

        if (Money::isPositive($b->balance())) {
            $mail->line('Balance due: '.Money::format($b->balance()).(config('bookease.payments.online')
                ? '. You can pay it with GCash or Maya from your booking page, or at the front desk.'
                : ', payable at the resort\'s front desk.'));
        } else {
            $mail->line('Your stay is fully paid.');
        }

        return $mail
            ->line('Labnasan Resort is in Barangay Bacubac, Basey, Samar.')
            ->action('View your booking', route('guest.bookings.show', $b));
    }
}
