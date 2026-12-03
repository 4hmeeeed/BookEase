<?php

namespace Tests\Feature;

use App\Exceptions\InvalidStayException;
use App\Models\Cottage;
use App\Services\AvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner's rules (Nov 2026): at most 2 nights, reserved 3 to 5 days before
 * arrival. The date pickers must offer exactly the dates the server accepts.
 */
class BookingRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'bookease.max_nights' => 2,
            'bookease.booking_window_days' => 5,
            'bookease.min_advance_days' => 3,
        ]);
        $this->travelTo('2026-12-03 09:00:00');
    }

    public function test_check_in_range_is_three_to_five_days_ahead(): void
    {
        [$first, $last] = app(AvailabilityService::class)->checkInRange();

        $this->assertSame('2026-12-06', $first->toDateString());
        $this->assertSame('2026-12-08', $last->toDateString());
    }

    public function test_server_accepts_the_edges_and_refuses_outside_them(): void
    {
        $svc = app(AvailabilityService::class);

        $this->assertSame('2026-12-06', $svc->validateStay('2026-12-06', '2026-12-08')[0]->toDateString());
        $this->assertSame('2026-12-08', $svc->validateStay('2026-12-08', '2026-12-10')[0]->toDateString());

        foreach ([['2026-12-05', '2026-12-06'], ['2026-12-09', '2026-12-10'], ['2026-12-06', '2026-12-09']] as [$in, $out]) {
            try {
                $svc->validateStay($in, $out);
                $this->fail("{$in} → {$out} should be refused");
            } catch (InvalidStayException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_three_night_stay_message_names_the_limit(): void
    {
        $this->expectException(InvalidStayException::class);
        $this->expectExceptionMessage('limited to 2 nights');

        app(AvailabilityService::class)->validateStay('2026-12-06', '2026-12-09');
    }

    public function test_too_far_ahead_message_states_the_rule(): void
    {
        $this->expectException(InvalidStayException::class);
        $this->expectExceptionMessage('3 to 5 days before arrival');

        app(AvailabilityService::class)->validateStay('2026-12-09', '2026-12-10');
    }

    public function test_cottages_search_dates_follow_the_rules(): void
    {
        Cottage::factory()->create();

        $this->get('/cottages')
            ->assertOk()
            ->assertSee('min="2026-12-06"', false)
            ->assertSee('max="2026-12-08"', false)
            ->assertSee('Reservations are made 3 to 5 days before arrival, for up to 2 nights.');
    }

    public function test_home_search_dates_follow_the_rules(): void
    {
        Cottage::factory()->create();

        $this->get('/')
            ->assertOk()
            ->assertSee('min="2026-12-06"', false)
            ->assertSee('max="2026-12-08"', false);
    }
}
