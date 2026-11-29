<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\User;
use App\Notifications\ArrivalReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * The day before check-in, confirmed guests get one email with the time to
 * arrive, what they still owe, and where the resort is.
 */
class ArrivalReminderTest extends TestCase
{
    use RefreshDatabase;

    private User $guest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-09 08:00:00');
        config(['bookease.check_in_time' => '10:00', 'bookease.check_out_time' => '10:00']);
        Notification::fake();
        $this->guest = User::factory()->create();
    }

    private function booking(string $checkIn, BookingStatus $status = BookingStatus::Confirmed): Booking
    {
        return Booking::factory()
            ->for(Cottage::factory()->create(['name' => 'Seaside Cottage']))
            ->for($this->guest)
            ->stay($checkIn, '2026-12-13')
            ->status($status)
            ->create();
    }

    private function sendReminders(): void
    {
        $this->artisan('bookings:send-arrival-reminders')->assertSuccessful();
    }

    public function test_confirmed_guests_arriving_tomorrow_get_one_reminder(): void
    {
        $booking = $this->booking('2026-12-10');

        $this->sendReminders();
        $this->sendReminders();

        Notification::assertSentToTimes($this->guest, ArrivalReminder::class, 1);
        $this->assertNotNull($booking->fresh()->reminder_sent_at);
    }

    public function test_the_email_says_when_to_come_and_what_is_owed(): void
    {
        $booking = $this->booking('2026-12-10');

        $this->sendReminders();

        $mail = Notification::sent($this->guest, ArrivalReminder::class)->first()->toMail($this->guest);
        $text = implode("\n", array_merge([$mail->subject], $mail->introLines));

        $this->assertStringContainsString('See you tomorrow', $text);
        $this->assertStringContainsString('Seaside Cottage', $text);
        $this->assertStringContainsString('Check-in is from 10:00 AM', $text);
        $this->assertStringContainsString($booking->reference_code, $text);
        $this->assertStringContainsString('Balance due:', $text);
        $this->assertStringContainsString('Basey, Samar', $text);
    }

    public function test_other_bookings_get_no_reminder(): void
    {
        $this->booking('2026-12-11');                              // not tomorrow
        $this->booking('2026-12-10', BookingStatus::Pending);      // not confirmed yet
        $this->booking('2026-12-10', BookingStatus::Cancelled);

        $this->sendReminders();

        Notification::assertNothingSent();
    }

    public function test_page_visits_send_reminders_on_hosting_without_cron(): void
    {
        config(['bookease.maintenance.on_requests' => true]);
        $this->booking('2026-12-10');

        $this->get('/')->assertOk();

        Notification::assertSentToTimes($this->guest, ArrivalReminder::class, 1);
    }
}
