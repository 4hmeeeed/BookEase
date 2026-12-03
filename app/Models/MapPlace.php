<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A building or landmark on the beach map, placed by the owner. x and y are
 * its centre on an 820 × 460 board with the sea along the top. Each building
 * holds one unit (a two-storey bahay kubo is booked whole, both floors
 * together); landmarks hold none.
 */
class MapPlace extends Model
{
    public const BOARD_WIDTH = 820;

    public const BOARD_HEIGHT = 460;

    /** The shore line: nothing is placed in the sea. */
    public const SHORE_Y = 100;

    public const LABEL_MAX = 60;

    /** kind => [name, floors, width, height] */
    public const KINDS = [
        'cottage' => ['Cottage', [1], 58, 38],
        'kubo' => ['Bahay kubo', [1], 70, 100], // two storeys, booked as one house
        'hall' => ['Function hall', [1], 250, 92],
        'landmark' => ['Landmark', [], 72, 52],
    ];

    /**
     * Room a kind's names take around its box on the map, [left, top, right,
     * bottom]: beside a cottage, under a bahay kubo or a landmark. Palms keep
     * out of it. The owner's editor uses the same numbers (map-editor.js).
     */
    public const LABEL_ROOM = [
        'cottage' => [6, 6, 150, 6],
        'kubo' => [32, 6, 32, 36],
        'hall' => [6, 6, 6, 6],
        'landmark' => [50, 6, 50, 26],
    ];

    /**
     * Coconut palms on the sand: [x, y of the trunk's foot, scale, turn of the
     * crown in degrees, lean]. A palm is drawn only where it doesn't touch a
     * building or its names, so moving a building clears the palms in its way.
     */
    public const PALMS = [
        [30, 112, 1.0, 10, 4], [232, 106, 0.95, 50, -3], [322, 116, 1.05, 85, 3], [462, 110, 0.9, 130, -4],
        [612, 104, 0.85, 20, 3], [796, 116, 1.0, 160, -3], [34, 196, 0.9, 200, 3], [40, 268, 1.0, 240, -4],
        [794, 214, 1.1, 280, -3], [786, 318, 0.9, 310, 4], [798, 424, 1.0, 30, -3], [424, 334, 1.1, 70, 3],
        [356, 418, 0.95, 110, -4], [458, 450, 0.9, 150, 3], [26, 452, 0.9, 190, -3], [252, 300, 0.85, 220, 3],
        [440, 196, 0.9, 260, -3], [300, 458, 0.8, 300, 4], [180, 458, 0.8, 340, -3], [500, 250, 0.9, 45, 3],
        [392, 298, 0.85, 15, -3], [110, 458, 0.75, 75, 3],
    ];

    protected $fillable = ['kind', 'label', 'x', 'y'];

    protected function casts(): array
    {
        return ['x' => 'integer', 'y' => 'integer'];
    }

    public function units(): HasMany
    {
        return $this->hasMany(Cottage::class, 'map_place_id')->orderBy('map_floor');
    }

    /** @return list<int> */
    public function floors(): array
    {
        return self::KINDS[$this->kind][1] ?? [];
    }

    public function kindName(): string
    {
        return self::KINDS[$this->kind][0] ?? 'Place';
    }

    /** @return array{0: int, 1: int} width, height on the board */
    public function size(): array
    {
        return [self::KINDS[$this->kind][2] ?? 60, self::KINDS[$this->kind][3] ?? 40];
    }

    /** @return array{0: float, 1: float, 2: float, 3: float} left, top, right, bottom of the building with its names */
    public function footprint(): array
    {
        [$w, $h] = $this->size();
        [$left, $top, $right, $bottom] = self::LABEL_ROOM[$this->kind] ?? [6, 6, 6, 6];

        return [$this->x - $w / 2 - $left, $this->y - $h / 2 - $top, $this->x + $w / 2 + $right, $this->y + $h / 2 + $bottom];
    }

    /**
     * A palm's crown and trunk: the crown is about 44 across at scale 1,
     * centred 26 above the foot and shifted by the lean.
     *
     * @param  array{0: int, 1: int, 2: float, 3: int, 4: int}  $palm  one of PALMS
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    public static function palmBox(array $palm): array
    {
        [$x, $y, $scale, , $lean] = $palm;
        $crownX = $x + $lean * $scale;

        return [$crownX - 22 * $scale, $y - 48 * $scale, $crownX + 22 * $scale, $y + 4];
    }

    /** @param  array{0: float, 1: float, 2: float, 3: float}  $a  left, top, right, bottom */
    public static function overlaps(array $a, array $b): bool
    {
        return $a[2] > $b[0] && $a[0] < $b[2] && $a[3] > $b[1] && $a[1] < $b[3];
    }

    /**
     * The palms clear of every place, keyed by their index in PALMS.
     *
     * @param  iterable<MapPlace>  $places
     * @return array<int, array{0: int, 1: int, 2: float, 3: int, 4: int}>
     */
    public static function palmsClearOf(iterable $places): array
    {
        $footprints = collect($places)->map(fn (MapPlace $place) => $place->footprint());

        return array_filter(self::PALMS, fn (array $palm) => $footprints->doesntContain(
            fn (array $footprint) => self::overlaps(self::palmBox($palm), $footprint),
        ));
    }

    public static function floorName(int $floor): string
    {
        return $floor === 2 ? 'upper floor' : 'ground floor';
    }

    /**
     * Where a unit is, in words for guests and the chatbot: the owner's label,
     * or the building and its rough position, plus the floor of a bahay kubo.
     */
    public function describe(?int $floor = null): string
    {
        $where = filled($this->label)
            ? $this->label
            : $this->kindName().', '.($this->y < 230 ? 'near the sea' : 'further from the sea').', '
                .match (true) {
                    $this->x < self::BOARD_WIDTH / 3 => 'left side',
                    $this->x < self::BOARD_WIDTH * 2 / 3 => 'middle',
                    default => 'right side',
                };

        return count($this->floors()) > 1 && $floor !== null ? $where.', '.self::floorName($floor) : $where;
    }
}
