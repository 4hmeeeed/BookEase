<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\User;
use App\Services\BeachMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The beach map, redrawn from the owner's sketch: the owner pins each unit to
 * a spot; guests tap spots to open units (Free/Booked for their dates); staff
 * see today's occupancy.
 */
class BeachMapTest extends TestCase
{
    use RefreshDatabase;

    private Cottage $cottage;

    private Cottage $kubo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 09:00:00');
        $this->cottage = Cottage::factory()->create(['name' => 'Seaside Cottage', 'map_spot' => 'cottage-1']);
        $this->kubo = Cottage::factory()->create(['name' => 'Kubo Uno', 'map_spot' => 'kubo-1']);
    }

    private function cottageForm(array $overrides = []): array
    {
        return array_merge(['name' => 'Kubo Dos', 'type' => 'bahay_kubo', 'capacity' => 6, 'price_per_night' => '3000', 'is_active' => 1], $overrides);
    }

    public function test_the_owner_pins_a_unit_to_a_free_spot_only(): void
    {
        $owner = User::factory()->admin()->create();

        $this->actingAs($owner)->post('/admin/cottages', $this->cottageForm(['map_spot' => 'kubo-2']))->assertSessionHasNoErrors();
        $this->assertSame('kubo-2', Cottage::where('name', 'Kubo Dos')->sole()->map_spot);
        $this->assertSame('Bahay kubo', Cottage::where('name', 'Kubo Dos')->sole()->type->label());

        $this->actingAs($owner)->post('/admin/cottages', $this->cottageForm(['name' => 'Kubo Tres', 'map_spot' => 'kubo-1']))
            ->assertSessionHasErrors('map_spot');
        $this->actingAs($owner)->post('/admin/cottages', $this->cottageForm(['name' => 'Kubo Tres', 'map_spot' => 'karaoke']))
            ->assertSessionHasErrors('map_spot');

        // Saving a unit keeps its own spot, and "Not on the map" clears it.
        $this->actingAs($owner)->put("/admin/cottages/{$this->kubo->id}", $this->cottageForm(['name' => 'Kubo Uno', 'map_spot' => 'kubo-1']))
            ->assertSessionHasNoErrors();
        $this->actingAs($owner)->put("/admin/cottages/{$this->kubo->id}", $this->cottageForm(['name' => 'Kubo Uno', 'map_spot' => '']))
            ->assertSessionHasNoErrors();
        $this->assertNull($this->kubo->fresh()->map_spot);

        $this->actingAs($owner)->get("/admin/cottages/{$this->cottage->id}/edit")
            ->assertOk()->assertSee('Spot on the beach map')->assertSee('(now: Kubo Dos)');
    }

    public function test_guests_see_the_map_and_tap_through_to_units(): void
    {
        $this->get('/cottages')->assertOk()
            ->assertSee('The beach at a glance')
            ->assertSee('Karaoke stage')
            ->assertSee('Function hall')
            ->assertSee(route('cottages.show', $this->cottage), false)
            ->assertSee(route('cottages.show', $this->kubo), false);
    }

    public function test_with_dates_the_map_says_which_units_are_free(): void
    {
        Booking::factory()->for($this->kubo)->stay('2026-12-10', '2026-12-12')->status(BookingStatus::Confirmed)->create();

        $spots = app(BeachMapService::class)->forGuests(
            \Carbon\CarbonImmutable::parse('2026-12-10'), \Carbon\CarbonImmutable::parse('2026-12-11'));

        $this->assertSame('free', $spots['cottage-1']['status']);
        $this->assertSame('booked', $spots['kubo-1']['status']);
        $this->assertNull($spots['kubo-2']['cottage']);
        $this->assertStringContainsString('check_in=2026-12-10', $spots['cottage-1']['url']);

        $this->get('/cottages?check_in=2026-12-10&check_out=2026-12-11')->assertOk()->assertSee('Booked for your dates');
    }

    /** TC-03: the list shows only free units; a booked unit on the map can't be reserved for those dates. */
    public function test_tc03_booked_units_are_on_the_map_but_not_bookable_or_listed(): void
    {
        Booking::factory()->for($this->kubo)->stay('2026-12-10', '2026-12-12')->status(BookingStatus::Confirmed)->create();
        $guest = \App\Models\User::factory()->create();

        $this->get('/cottages?check_in=2026-12-10&check_out=2026-12-11')
            ->assertOk()
            ->assertSee('Booked for your dates')
            ->assertSeeInOrder(['Seaside Cottage', 'Free for your dates'])
            ->assertViewHas('cottages', fn ($list) => $list->pluck('id')->all() === [$this->cottage->id]);

        $this->actingAs($guest)->post("/cottages/{$this->kubo->id}/book", [
            'check_in' => '2026-12-10', 'check_out' => '2026-12-11', 'guests_count' => 2,
            'phone' => '09171234567', 'agree' => '1',
        ])->assertSessionHasNoErrors()->assertSessionHas('error');

        $this->assertSame(1, Booking::count());
    }

    public function test_no_map_until_the_owner_places_a_unit(): void
    {
        Cottage::query()->update(['map_spot' => null]);

        $this->get('/cottages')->assertOk()->assertDontSee('The beach at a glance');
    }

    public function test_delisted_units_leave_the_map(): void
    {
        $this->kubo->update(['is_active' => false]);

        $this->assertNull(app(BeachMapService::class)->forGuests()['kubo-1']['cottage']);
    }

    public function test_the_chatbot_knows_where_each_unit_is(): void
    {
        $context = app(\App\Services\ChatbotService::class)->buildContext();

        $this->assertStringContainsString('GROUNDS: The sea runs along one side.', $context);
        $this->assertStringContainsString('Location on the grounds: Bahay kubo, front left.', $context);
    }

    public function test_staff_see_who_is_where_today(): void
    {
        $third = Cottage::factory()->create(['map_spot' => 'cottage-2']);
        $fourth = Cottage::factory()->create(['map_spot' => 'cottage-3']);

        $inHouse = Booking::factory()->for($this->cottage)->stay('2026-11-30', '2026-12-03')->status(BookingStatus::CheckedIn)->create();
        Booking::factory()->for($this->kubo)->stay('2026-12-01', '2026-12-02')->status(BookingStatus::Confirmed)->create();
        Booking::factory()->for($third)->stay('2026-11-29', '2026-12-01')->status(BookingStatus::CheckedIn)->create();
        // Leaving today and a new guest arriving: the unit still reads "due out".
        Booking::factory()->for($third)->stay('2026-12-01', '2026-12-04')->status(BookingStatus::Confirmed)->create();

        $spots = app(BeachMapService::class)->forStaffToday();

        $this->assertSame('in_house', $spots['cottage-1']['status']);
        $this->assertSame($inHouse->id, $spots['cottage-1']['booking']->id);
        $this->assertSame('arriving', $spots['kubo-1']['status']);
        $this->assertSame('departing', $spots['cottage-2']['status']);
        $this->assertSame('free', $spots['cottage-3']['status']);
        $this->assertNull($spots['cottage-3']['url']);

        $this->actingAs(User::factory()->staff()->create())->get('/staff')
            ->assertOk()->assertSee('Today on the beach')
            ->assertSee(route('staff.bookings.show', $inHouse), false);
    }
}
