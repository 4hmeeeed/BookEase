<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A building or landmark on the beach map, placed by the owner. x and y are
 * its centre on an 820 × 460 board with the sea along the top. Buildings hold
 * units (a two-storey bahay kubo holds one per floor); landmarks hold none.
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
        'kubo' => ['Bahay kubo', [1, 2], 70, 100],
        'hall' => ['Function hall', [1], 250, 92],
        'landmark' => ['Landmark', [], 72, 52],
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
