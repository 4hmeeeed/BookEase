<?php

namespace Tests\Feature;

use App\Enums\CottageType;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\MapPlace;
use App\Models\User;
use App\Services\BeachMapService;
use App\Services\ChatbotService;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The function hall is rented by the hour (owner, 2026-12-04: ₱200 an hour).
 * BookEase books whole nights only, so the hall is shown, priced per hour and
 * reserved by contacting the resort: never booked online, never in the
 * nightly lists, availability or occupancy.
 */
class FunctionHallTest extends TestCase
{
    use RefreshDatabase;

    private Cottage $hall;

    private Cottage $cottage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 09:00:00');
        config(['bookease.contact.phone' => '0917 555 0123']);

        $this->hall = Cottage::factory()->onMap(MapPlace::where('kind', 'hall')->sole())->create([
            'name' => 'Function Hall', 'type' => CottageType::FunctionHall, 'price_per_night' => '200.00', 'capacity' => 50,
        ]);
        $this->cottage = Cottage::factory()->onMap(MapPlace::where('label', 'Cottage row, 1st from the sea')->sole())->create([
            'name' => 'White Cottage 1', 'type' => CottageType::Cottage, 'price_per_night' => '500.00',
        ]);
    }

    /** @param  list<array{place: MapPlace, units: array<int, array<string, mixed>>}>  $map */
    private function spotOf(array $map, Cottage $unit): ?array
    {
        foreach ($map as $entry) {
            foreach ($entry['units'] as $spot) {
                if ($spot['cottage']?->is($unit)) {
                    return $spot;
                }
            }
        }

        return null;
    }

    public function test_the_hall_page_gives_the_hourly_rate_and_how_to_reserve_it(): void
    {
        $this->get("/cottages/{$this->hall->id}")->assertOk()
            ->assertSee('Function Hall')
            ->assertSeeInOrder(['Hourly rate', '₱200.00', 'per hour'])
            ->assertSeeInOrder(['Holds up to', '50', 'guests'])
            ->assertSee('Reserve it by contacting the resort')
            ->assertSee('0917 555 0123')
            ->assertDontSee('Nightly rate')
            ->assertDontSee('Sleeps up to')
            ->assertDontSee('Pick your dates');
    }

    public function test_the_hall_cannot_be_booked_online(): void
    {
        $guest = User::factory()->create();

        $this->actingAs($guest)->post("/cottages/{$this->hall->id}/book", [
            'check_in' => '2026-12-10', 'check_out' => '2026-12-11', 'guests_count' => 1,
            'phone' => '09171234567', 'agree' => '1',
        ])->assertSessionHas('error', fn (string $message) => str_contains($message, 'contacting the resort'));
        $this->assertSame(0, Booking::count());

        $this->actingAs($guest)->get("/cottages/{$this->hall->id}/book?check_in=2026-12-10&check_out=2026-12-11")->assertNotFound();
        $this->get("/cottages/{$this->hall->id}/availability?month=2026-12")->assertNotFound();
        $this->get("/cottages/{$this->hall->id}/quote?check_in=2026-12-10&check_out=2026-12-11")->assertNotFound();
    }

    public function test_the_map_shows_the_hall_by_the_hour_never_free_or_booked(): void
    {
        $map = app(BeachMapService::class);
        $withDates = $map->forGuests(CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-12-11'));

        $this->assertNull($this->spotOf($withDates, $this->hall)['status']);
        $this->assertSame(route('cottages.show', $this->hall), $this->spotOf($withDates, $this->hall)['url'], 'no dates: they mean nothing for the hall');
        $this->assertSame('free', $this->spotOf($withDates, $this->cottage)['status']);
        $this->assertNull($this->spotOf($map->forStaffToday(), $this->hall)['status']);

        $this->get('/cottages?check_in=2026-12-10&check_out=2026-12-11')->assertOk()
            ->assertSee('Function Hall, ₱200.00/hour. Open this unit')
            ->assertSee('>₱200.00/hour</text>', false);
    }

    public function test_nightly_lists_starting_rate_and_occupancy_leave_the_hall_out(): void
    {
        $onlyTheCottage = fn ($list) => $list->pluck('id')->all() === [$this->cottage->id];

        $this->get('/cottages')->assertOk()->assertViewHas('cottages', $onlyTheCottage);
        $this->get('/cottages?check_in=2026-12-10&check_out=2026-12-11')->assertOk()->assertViewHas('cottages', $onlyTheCottage);
        $this->get('/')->assertOk()
            ->assertViewHas('fromRate', '₱500.00')
            ->assertViewHas('unitCount', 1)
            ->assertViewHas('cottages', $onlyTheCottage);
        $this->get("/cottages/{$this->cottage->id}")->assertViewHas('others', fn ($others) => $others->isEmpty());

        $this->assertSame(1, app(ReportService::class)->today()['units']);
        $this->actingAs(User::factory()->admin()->create())->get('/admin/reports')->assertOk()
            ->assertViewHas('daily', fn (array $daily) => collect($daily)->every(fn (array $day) => $day['units'] === 1));
    }

    public function test_the_chatbot_quotes_the_hall_by_the_hour_and_how_to_reserve_it(): void
    {
        $context = app(ChatbotService::class)->buildContext();

        $this->assertStringContainsString('1. White Cottage 1 (Cottage), up to', $context);
        $this->assertStringContainsString('RENTED BY THE HOUR (not booked on this website; guests reserve by contacting the resort):', $context);
        $this->assertStringContainsString('- Function Hall (Function hall), PHP 200.00 per hour, holds up to 50 people.', $context);
        $this->assertStringNotContainsString('Function Hall (Function hall), up to', $context);

        $freeTable = substr($context, strpos($context, 'FREE UNITS BY NIGHT'));
        $freeTable = substr($freeTable, 0, strpos($freeTable, "\n\n"));
        $this->assertStringContainsString('White Cottage 1', $freeTable);
        $this->assertStringNotContainsString('Function Hall', $freeTable);
    }

    public function test_the_owners_list_shows_the_hall_rate_per_hour(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/admin/cottages')->assertOk()
            ->assertSeeInOrder(['Function Hall', 'reserved by contacting the resort', '₱200.00', 'per hour'])
            ->assertSeeInOrder(['White Cottage 1', '₱500.00', 'per night']);
    }
}
