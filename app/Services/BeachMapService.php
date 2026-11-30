<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Cottage;
use App\Support\BeachMap;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What each spot on the beach map shows: which unit is there, its status,
 * and where tapping it goes. Spots with no unit pinned to them are drawn as
 * plain landmarks.
 *
 * @phpstan-type Spot array{cottage: ?Cottage, status: ?string, url: ?string, booking: ?Booking}
 */
class BeachMapService
{
    public function __construct(private readonly AvailabilityService $availability) {}

    /** Any listed unit pinned to the map yet? */
    public function hasPlacedUnits(): bool
    {
        return Cottage::active()->whereNotNull('map_spot')->exists();
    }

    /**
     * Guests: every listed unit links to its page. With stay dates, each is
     * marked 'free' or 'booked' for those dates.
     *
     * @return array<string, Spot>
     */
    public function forGuests(?CarbonImmutable $checkIn = null, ?CarbonImmutable $checkOut = null): array
    {
        $placed = $this->placed();

        $freeIds = $checkIn && $checkOut
            ? $this->availability->availableCottages($checkIn, $checkOut)->pluck('cottages.id')->map(fn ($id) => (int) $id)->all()
            : null;

        return $this->spots($placed, function (Cottage $cottage) use ($freeIds, $checkIn, $checkOut) {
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
     * Tapping an occupied spot opens that booking.
     *
     * @return array<string, Spot>
     */
    public function forStaffToday(): array
    {
        $today = CarbonImmutable::today()->toDateString();
        $placed = $this->placed();

        $bookings = Booking::query()
            ->whereIn('cottage_id', $placed->pluck('id'))
            ->where(fn ($q) => $q
                ->where('status', BookingStatus::CheckedIn)
                ->orWhere(fn ($q) => $q->where('status', BookingStatus::Confirmed)
                    ->where('check_in', '<=', $today)
                    ->where('check_out', '>', $today)))
            ->with('user')
            ->get()
            ->groupBy('cottage_id');

        return $this->spots($placed, function (Cottage $cottage) use ($bookings, $today) {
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

    /** @return Collection<string, Cottage> listed units by spot */
    private function placed(): Collection
    {
        return Cottage::active()->whereNotNull('map_spot')->get()->keyBy('map_spot');
    }

    /**
     * @param  Collection<string, Cottage>  $placed
     * @param  callable(Cottage): array{status: ?string, url: ?string, booking: ?Booking}  $describe
     * @return array<string, Spot>
     */
    private function spots(Collection $placed, callable $describe): array
    {
        $spots = [];

        foreach (BeachMap::keys() as $key) {
            $cottage = $placed->get($key);
            $spots[$key] = ['cottage' => $cottage] + ($cottage
                ? $describe($cottage)
                : ['status' => null, 'url' => null, 'booking' => null]);
        }

        return $spots;
    }
}
