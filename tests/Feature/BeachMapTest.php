<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\MapPlace;
use App\Models\User;
use App\Services\BeachMapService;
use App\Services\ChatbotService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The beach map. The owner lays it out: drags buildings and landmarks into
 * place, adds or removes them, and pins a unit to each building (a two-storey
 * bahay kubo is one unit, both floors). Guests tap units to open them (Free/Booked for
 * their dates); staff see today's occupancy.
 */
class BeachMapTest extends TestCase
{
    use RefreshDatabase;

    private Cottage $cottage;

    private Cottage $kubo;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 09:00:00');
        $this->owner = User::factory()->admin()->create();
        $this->cottage = Cottage::factory()->onMap($this->place('Cottage row, 1st from the sea'))->create(['name' => 'Seaside Cottage']);
        $this->kubo = Cottage::factory()->onMap($this->place('Bahay kubo, front left'))->create(['name' => 'Kubo Uno']);
    }

    private function place(string $label): MapPlace
    {
        return MapPlace::where('label', $label)->sole();
    }

    /** @param  list<array{place: MapPlace, units: array<int, array<string, mixed>>}>  $map */
    private function spotOf(array $map, Cottage $cottage): ?array
    {
        foreach ($map as $entry) {
            foreach ($entry['units'] as $floor => $spot) {
                if ($spot['cottage']?->is($cottage)) {
                    return $spot + ['floor' => $floor, 'place' => $entry['place']];
                }
            }
        }

        return null;
    }

    /** Just the map's drawing, out of a whole page. */
    private function mapIn(string $page): string
    {
        $map = substr($page, strpos($page, '<svg viewBox="0 0 820 460"'));

        return substr($map, 0, strpos($map, '</svg>'));
    }

    /** The editor's payload for the current layout, ready to change. */
    private function layout(): array
    {
        return MapPlace::with('units')->orderBy('id')->get()->map(fn (MapPlace $p) => [
            'id' => $p->id, 'kind' => $p->kind, 'label' => $p->label, 'x' => $p->x, 'y' => $p->y,
            'units' => $p->units->mapWithKeys(fn (Cottage $c) => [$c->map_floor => $c->id])->all(),
        ])->all();
    }

    private function saveLayout(array $places)
    {
        return $this->actingAs($this->owner)->put('/admin/beach-map', ['layout' => json_encode($places)]);
    }

    public function test_the_owners_sketch_is_the_starting_layout(): void
    {
        $this->assertSame(4, MapPlace::where('kind', 'cottage')->count());
        $this->assertSame(4, MapPlace::where('kind', 'kubo')->count());
        $this->assertSame(1, MapPlace::where('kind', 'hall')->count());
        $this->assertSame('Karaoke stage', MapPlace::where('kind', 'landmark')->sole()->label);
        $this->assertSame([1], $this->place('Bahay kubo, front left')->floors(), 'a bahay kubo is booked whole, both floors together');
    }

    public function test_the_owner_moves_adds_and_removes_places_and_pins_a_unit_to_each_building(): void
    {
        $second = Cottage::factory()->create(['name' => 'Kubo Dos']);
        $places = $this->layout();
        $kuboIndex = collect($places)->search(fn ($p) => $p['label'] === 'Bahay kubo, front left');
        $hallIndex = collect($places)->search(fn ($p) => $p['kind'] === 'hall');

        $places[$kuboIndex]['x'] = 600;
        $places[$kuboIndex]['y'] = 220;
        $places[$kuboIndex]['units'] = [1 => $second->id];
        unset($places[$hallIndex]);
        $places[] = ['id' => null, 'kind' => 'landmark', 'label' => 'Shower <b>area</b>', 'x' => 300, 'y' => 400, 'units' => []];

        $this->saveLayout(array_values($places))->assertRedirect('/admin/beach-map')->assertSessionHasNoErrors();

        $kubo = $this->place('Bahay kubo, front left');
        $this->assertSame([600, 220], [$kubo->x, $kubo->y]);
        $this->assertSame([$kubo->id, 1], [$second->fresh()->map_place_id, $second->fresh()->map_floor]);
        $this->assertNull($this->kubo->fresh()->map_place_id, 'the unit it replaced is off the map');
        $this->assertSame(0, MapPlace::where('kind', 'hall')->count());
        $this->assertSame('Shower area', MapPlace::where('kind', 'landmark')->latest('id')->value('label'));

        $this->actingAs($this->owner)->get('/admin/beach-map')->assertOk()->assertSee('Kubo Dos')->assertSee('Shower area');
    }

    public function test_the_layout_is_checked_before_saving(): void
    {
        $places = $this->layout();
        $first = collect($places)->search(fn ($p) => $p['label'] === 'Cottage row, 2nd from the sea');
        $kubo = collect($places)->search(fn ($p) => $p['label'] === 'Bahay kubo, front right');
        $stage = collect($places)->search(fn ($p) => $p['kind'] === 'landmark');
        $spare = Cottage::factory()->create()->id;

        $bad = [
            'one unit in two places' => fn ($p) => [...$p, $first => ['units' => [1 => $this->cottage->id]] + $p[$first]],
            'a cottage has no 2nd floor' => fn ($p) => [...$p, $first => ['units' => [2 => $spare]] + $p[$first]],
            'a kubo is booked whole, not by floor' => fn ($p) => [...$p, $kubo => ['units' => [2 => $spare]] + $p[$kubo]],
            'landmarks hold no units' => fn ($p) => [...$p, $stage => ['units' => [1 => $spare]] + $p[$stage]],
            'landmarks need a name' => fn ($p) => [...$p, $stage => ['label' => ''] + $p[$stage]],
            'off the board' => fn ($p) => [...$p, $kubo => ['x' => 900] + $p[$kubo]],
            'unknown kind' => fn ($p) => [...$p, $kubo => ['kind' => 'pool'] + $p[$kubo]],
            'unknown unit' => fn ($p) => [...$p, $kubo => ['units' => [1 => 9999]] + $p[$kubo]],
        ];

        foreach ($bad as $case => $break) {
            $this->saveLayout(array_values($break($places)))->assertRedirect();
            $this->assertTrue(session()->has('errors'), "Should be refused: {$case}");
        }

        $this->assertSame($this->place('Cottage row, 1st from the sea')->id, $this->cottage->fresh()->map_place_id);
        $this->actingAs($this->owner)->put('/admin/beach-map', ['layout' => 'not json'])->assertSessionHasErrors('layout');
    }

    public function test_only_the_owner_edits_the_map(): void
    {
        $this->actingAs(User::factory()->staff()->create())->get('/admin/beach-map')->assertForbidden();
        $this->actingAs(User::factory()->create())->put('/admin/beach-map', ['layout' => '[]'])->assertForbidden();
        $this->assertSame(10, MapPlace::count());

        $this->actingAs($this->owner)->get('/admin')->assertSee(route('admin.beach-map.edit'));
        $this->actingAs($this->owner)->get("/admin/cottages/{$this->cottage->id}/edit")->assertOk()->assertSee(route('admin.beach-map.edit'));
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

    public function test_palms_grow_only_where_no_building_or_name_stands(): void
    {
        $places = MapPlace::all();
        $clear = MapPlace::palmsClearOf($places);

        $this->assertGreaterThanOrEqual(10, count($clear), 'the starting layout leaves room for a good stand of palms');
        foreach ($clear as $palm) {
            foreach ($places as $place) {
                $this->assertFalse(MapPlace::overlaps(MapPlace::palmBox($palm), $place->footprint()), "a palm stands on {$place->label}");
            }
        }

        // The owner drags the empty cottage onto the first palm: that palm makes way.
        [$x, $y] = MapPlace::PALMS[0];
        $this->place('Cottage row, 4th from the sea')->update(['x' => $x + 20, 'y' => $y + 20]);
        $this->assertArrayHasKey(0, $clear);
        $this->assertArrayNotHasKey(0, MapPlace::palmsClearOf(MapPlace::all()));

        $this->get('/cottages')->assertSee('href="#bm-palm"', false);
        $this->actingAs($this->owner)->get('/admin/beach-map')->assertOk()
            ->assertSee('x-show="palmClear(0)"', false) // the editor shows or hides each palm as places move
            ->assertSee('href="#bm-palm"', false);
    }

    public function test_a_bahay_kubo_is_one_unit_both_floors_open_it(): void
    {
        $this->assertSame(1, $this->spotOf(app(BeachMapService::class)->forGuests(), $this->kubo)['floor']);

        $map = $this->mapIn($this->get('/cottages')->assertOk()->getContent());

        $this->assertSame(1, substr_count($map, 'href="'.route('cottages.show', $this->kubo).'"'), 'one link for the whole two-storey kubo');
        $this->assertStringNotContainsString('floor', strtolower(strip_tags($map)));
    }

    public function test_a_kubo_shows_its_name_and_rate_under_it(): void
    {
        $rate = Money::format($this->kubo->price_per_night).'/night';

        $this->get('/cottages')->assertOk()
            ->assertSee('>Kubo Uno</text>', false)
            ->assertSee('>'.$rate.'</text>', false);
    }

    public function test_every_unit_on_the_map_opens_on_click_and_hover_shows_it(): void
    {
        $map = $this->mapIn($this->get('/')->assertOk()->getContent());

        foreach ([$this->cottage, $this->kubo] as $unit) {
            $this->assertStringContainsString('<a href="'.route('cottages.show', $unit).'"', $map);
        }
        $this->assertStringContainsString('group-hover:opacity-100', $map, 'a unit lights up under the pointer');
    }

    public function test_with_dates_the_map_says_which_units_are_free(): void
    {
        Booking::factory()->for($this->kubo)->stay('2026-12-10', '2026-12-12')->status(BookingStatus::Confirmed)->create();

        $map = app(BeachMapService::class)->forGuests(CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-12-11'));

        $this->assertSame('free', $this->spotOf($map, $this->cottage)['status']);
        $this->assertSame('booked', $this->spotOf($map, $this->kubo)['status']);
        $this->assertStringContainsString('check_in=2026-12-10', $this->spotOf($map, $this->cottage)['url']);

        $this->get('/cottages?check_in=2026-12-10&check_out=2026-12-11')->assertOk()->assertSee('Booked for your dates');
    }

    /** TC-03: the list shows only free units; a booked unit on the map can't be reserved for those dates. */
    public function test_tc03_booked_units_are_on_the_map_but_not_bookable_or_listed(): void
    {
        Booking::factory()->for($this->kubo)->stay('2026-12-10', '2026-12-12')->status(BookingStatus::Confirmed)->create();
        $guest = User::factory()->create();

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
        Cottage::query()->update(['map_place_id' => null]);

        $this->get('/cottages')->assertOk()->assertDontSee('The beach at a glance');
    }

    public function test_delisted_units_leave_the_map(): void
    {
        $this->kubo->update(['is_active' => false]);

        $this->assertNull($this->spotOf(app(BeachMapService::class)->forGuests(), $this->kubo));
    }

    public function test_removing_a_place_takes_its_units_off_the_map(): void
    {
        $this->place('Bahay kubo, front left')->delete();

        $this->assertNull($this->kubo->fresh()->map_place_id);
    }

    public function test_the_chatbot_knows_where_each_unit_is(): void
    {
        MapPlace::create(['kind' => 'cottage', 'label' => null, 'x' => 700, 'y' => 420]);
        $unnamed = Cottage::factory()->onMap(MapPlace::latest('id')->first())->create(['name' => 'Back Cottage']);

        $context = app(ChatbotService::class)->buildContext();

        $this->assertStringContainsString('GROUNDS: The sea runs along one side.', $context);
        $this->assertStringContainsString('4 two-storey bahay kubo (each booked whole, both floors together)', $context);
        $this->assertStringNotContainsString('each floor can be booked', $context);
        $this->assertStringContainsString('Karaoke stage', $context);
        $this->assertStringContainsString('Location on the grounds: Bahay kubo, front left.', $context);
        $this->assertStringContainsString('Location on the grounds: Cottage, further from the sea, right side.', $context);
    }

    public function test_saving_the_layout_refreshes_what_the_chatbot_knows(): void
    {
        $before = app(ChatbotService::class)->buildContext();
        $places = $this->layout();
        $places[] = ['id' => null, 'kind' => 'landmark', 'label' => 'Parking', 'x' => 760, 'y' => 430, 'units' => []];

        $this->saveLayout($places)->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('Parking', $before);
        $this->assertStringContainsString('Parking', app(ChatbotService::class)->buildContext());
    }

    public function test_staff_see_who_is_where_today(): void
    {
        $third = Cottage::factory()->onMap($this->place('Cottage row, 2nd from the sea'))->create();
        $fourth = Cottage::factory()->onMap($this->place('Cottage row, 3rd from the sea'))->create();

        $inHouse = Booking::factory()->for($this->cottage)->stay('2026-11-30', '2026-12-03')->status(BookingStatus::CheckedIn)->create();
        Booking::factory()->for($this->kubo)->stay('2026-12-01', '2026-12-02')->status(BookingStatus::Confirmed)->create();
        Booking::factory()->for($third)->stay('2026-11-29', '2026-12-01')->status(BookingStatus::CheckedIn)->create();
        // Leaving today and a new guest arriving: the unit still reads "due out".
        Booking::factory()->for($third)->stay('2026-12-01', '2026-12-04')->status(BookingStatus::Confirmed)->create();

        $map = app(BeachMapService::class)->forStaffToday();

        $this->assertSame('in_house', $this->spotOf($map, $this->cottage)['status']);
        $this->assertSame($inHouse->id, $this->spotOf($map, $this->cottage)['booking']->id);
        $this->assertSame('arriving', $this->spotOf($map, $this->kubo)['status']);
        $this->assertSame('departing', $this->spotOf($map, $third)['status']);
        $this->assertSame('free', $this->spotOf($map, $fourth)['status']);
        $this->assertNull($this->spotOf($map, $fourth)['url']);

        $this->actingAs(User::factory()->staff()->create())->get('/staff')
            ->assertOk()->assertSee('Today on the beach')
            ->assertSee(route('staff.bookings.show', $inHouse), false);
    }
}
