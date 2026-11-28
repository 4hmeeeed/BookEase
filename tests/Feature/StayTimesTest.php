<?php

namespace Tests\Feature;

use App\Support\StayTimes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Check-in and check-out times come from config, so every page says the same thing. */
class StayTimesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_resort_checks_guests_in_and_out_at_ten_by_default(): void
    {
        config(['bookease.check_in_time' => null, 'bookease.check_out_time' => null]);

        $this->assertSame('10:00 AM', StayTimes::checkIn());
        $this->assertSame('10:00 AM', StayTimes::checkOut());
    }

    public function test_noon_reads_as_the_resort_says_it(): void
    {
        $this->assertSame('12:00 NN', StayTimes::clock('12:00', '10:00'));
        $this->assertSame('2:00 PM', StayTimes::clock('14:00', '10:00'));
        $this->assertSame('10:00 AM', StayTimes::clock('nonsense', '10:00'));
    }

    public function test_the_home_page_shows_the_configured_times(): void
    {
        config(['bookease.check_in_time' => '10:00', 'bookease.check_out_time' => '10:00']);

        $this->get('/')->assertOk()
            ->assertSee('Check-in · 10:00 AM')
            ->assertSee('Check-out · 10:00 AM')
            ->assertDontSee('2:00 PM')
            ->assertDontSee('12:00 NN');
    }
}
