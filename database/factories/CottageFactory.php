<?php

namespace Database\Factories;

use App\Enums\CottageType;
use App\Models\Cottage;
use App\Models\MapPlace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cottage>
 */
class CottageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucwords(fake()->unique()->words(2, true)).' Cottage',
            // nightly units only: a function hall isn't booked online (set its type explicitly)
            'type' => fake()->randomElement(array_values(array_filter(CottageType::cases(), fn (CottageType $t) => $t->bookedByTheNight()))),
            'capacity' => fake()->numberBetween(2, 12),
            'price_per_night' => fake()->numberBetween(8, 60).'00.00',
            'description' => fake()->sentence(14),
            'is_active' => true,
        ];
    }

    /** Pinned to a place on the beach map (floor 2 is a bahay kubo's upper floor). */
    public function onMap(MapPlace $place, int $floor = 1): static
    {
        return $this->state(['map_place_id' => $place->id, 'map_floor' => $floor]);
    }

    public function delisted(): static
    {
        return $this->state(['is_active' => false]);
    }
}
