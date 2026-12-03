<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\MapPlace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The beach map the owner lays out in Admin → Beach map: every place, and
 * for each building, which unit is there, its status, and where tapping it
 * goes. Units are keyed by floor (always 1 now: a two-storey bahay kubo is
 * booked whole).
 *
 * @phpstan-type Spot array{cottage: ?Cottage, status: ?string, url: ?string, booking: ?Booking}
 * @phpstan-type Entry array{place: MapPlace, units: array<int, Spot>}
 */
class BeachMapService
{
    public function __construct(private readonly AvailabilityService $availability) {}

    /** Any listed unit pinned to the map yet? */
    public function hasPlacedUnits(): bool
    {
        return Cottage::active()->whereNotNull('map_place_id')->exists();
    }

    /**
     * Guests: every listed unit links to its page. With stay dates, each is
     * marked 'free' or 'booked' for those dates.
     *
     * @return list<Entry>
     */
    public function forGuests(?CarbonImmutable $checkIn = null, ?CarbonImmutable $checkOut = null): array
    {
        $freeIds = $checkIn && $checkOut
            ? $this->availability->availableCottages($checkIn, $checkOut)->pluck('cottages.id')->map(fn ($id) => (int) $id)->all()
            : null;

        return $this->entries(function (Cottage $cottage) use ($freeIds, $checkIn, $checkOut) {
            if (! $cottage->bookedByTheNight()) {
                // the function hall: rented by the hour, so stay dates say nothing about it
                return ['status' => null, 'url' => route('cottages.show', $cottage), 'booking' => null];
            }

            $dates = $checkIn && $checkOut
                ? ['check_in' => $checkIn->toDateString(), 'check_out' => $checkOut->toDateString()]
                : [];

            return [
                'status' => $freeIds === null ? null : (in_array((int) $cottage->id, $freeIds, true) ? 'free' : 'booked'),
                'url' => route('cottages.show', [$cottage, ...$dates]),
                'booking' => null,
            ];
        });
    }

    /**
     * Staff: today at a glance. 'departing' (checked in, due out today or
     * overdue), 'in_house', 'arriving' (confirmed, due in), or 'free'.
     * Tapping an occupied unit opens that booking.
     *
     * @return list<Entry>
     */
    public function forStaffToday(): array
    {
        $today = CarbonImmutable::today()->toDateString();

        $bookings = Booking::query()
            ->whereIn('cottage_id', Cottage::active()->whereNotNull('map_place_id')->select('id'))
            ->where(fn ($q) => $q
                ->where('status', BookingStatus::CheckedIn)
                ->orWhere(fn ($q) => $q->where('status', BookingStatus::Confirmed)
                    ->where('check_in', '<=', $today)
                    ->where('check_out', '>', $today)))
            ->with('user')
            ->get()
            ->groupBy('cottage_id');

        return $this->entries(function (Cottage $cottage) use ($bookings, $today) {
            if (! $cottage->bookedByTheNight()) {
                return ['status' => null, 'url' => null, 'booking' => null]; // hall reservations aren't in BookEase
            }

            $here = $bookings->get($cottage->id, collect());

            // A guest still in the unit outranks the one arriving after them.
            $booking = $here->first(fn (Booking $b) => $b->status === BookingStatus::CheckedIn)
                ?? $here->first();

            $status = match (true) {
                $booking === null => 'free',
                $booking->status === BookingStatus::CheckedIn && $booking->check_out->toDateString() <= $today => 'departing',
                $booking->status === BookingStatus::CheckedIn => 'in_house',
                default => 'arriving',
            };

            return [
                'status' => $status,
                'url' => $booking ? route('staff.bookings.show', $booking) : null,
                'booking' => $booking,
            ];
        });
    }

    /**
     * The owner's editor: every place with the unit on each floor, by id.
     *
     * @return list<array{id: int, kind: string, label: ?string, x: int, y: int, units: array<int, int>}>
     */
    public function layout(): array
    {
        return MapPlace::with('units:id,map_place_id,map_floor')->orderBy('id')->get()
            ->map(fn (MapPlace $place) => [
                'id' => $place->id,
                'kind' => $place->kind,
                'label' => $place->label,
                'x' => $place->x,
                'y' => $place->y,
                'units' => (object) $place->units->mapWithKeys(fn (Cottage $c) => [$c->map_floor => $c->id])->all(),
            ])
            ->all();
    }

    /**
     * Save the owner's layout in one go: places kept, moved, added or removed,
     * and every unit's pin. Validated by BeachMapRequest.
     *
     * @param  list<array{id: ?int, kind: string, label: ?string, x: int, y: int, units: array<int, ?int>}>  $places
     */
    public function saveLayout(array $places): void
    {
        DB::transaction(function () use ($places) {
            $keep = array_values(array_filter(array_map(fn ($p) => $p['id'] ?? null, $places)));
            MapPlace::whereNotIn('id', $keep)->get()->each->delete();

            // Unpin everything first, so units can swap places without
            // tripping the one-unit-per-floor rule halfway through.
            Cottage::query()->whereNotNull('map_place_id')->update(['map_place_id' => null, 'map_floor' => 1]);

            foreach ($places as $data) {
                $place = isset($data['id']) ? MapPlace::findOrFail($data['id']) : new MapPlace;
                $place->fill([
                    'kind' => $data['kind'],
                    'label' => filled($data['label'] ?? null) ? $data['label'] : null,
                    'x' => $data['x'],
                    'y' => $data['y'],
                ])->save();

                foreach ($data['units'] ?? [] as $floor => $cottageId) {
                    if ($cottageId) {
                        Cottage::whereKey($cottageId)->update(['map_place_id' => $place->id, 'map_floor' => (int) $floor]);
                    }
                }
            }
        });

        ChatbotService::forgetContext();
    }

    /**
     * @param  callable(Cottage): array{status: ?string, url: ?string, booking: ?Booking}  $describe
     * @return list<Entry>
     */
    private function entries(callable $describe): array
    {
        /** @var Collection<int, Collection<int, Cottage>> $units */
        $units = Cottage::active()->whereNotNull('map_place_id')->get()->groupBy('map_place_id');

        return MapPlace::orderBy('id')->get()->map(function (MapPlace $place) use ($units, $describe) {
            $here = $units->get($place->id, collect())->keyBy('map_floor');
            $floors = [];

            foreach ($place->floors() as $floor) {
                $cottage = $here->get($floor);
                $floors[$floor] = ['cottage' => $cottage] + ($cottage
                    ? $describe($cottage)
                    : ['status' => null, 'url' => null, 'booking' => null]);
            }

            return ['place' => $place, 'units' => $floors];
        })->all();
    }
}
