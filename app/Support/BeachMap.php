<?php

namespace App\Support;

/**
 * The spots on Labnasan's beach map, drawn from the owner's sketch
 * (beach-layout/): four cottages in a row on the left, the karaoke stage in
 * the middle, the function hall below them, and four two-storey bahay kubo
 * on the right. The owner pins each unit to a spot in Admin → Cottages.
 * The karaoke stage is a landmark only; it can't be booked.
 */
final class BeachMap
{
    /** spot key => what the owner sees when picking it */
    public const SPOTS = [
        'cottage-1' => 'Cottage row, 1st from the sea',
        'cottage-2' => 'Cottage row, 2nd from the sea',
        'cottage-3' => 'Cottage row, 3rd from the sea',
        'cottage-4' => 'Cottage row, 4th from the sea',
        'kubo-1' => 'Bahay kubo, front left',
        'kubo-2' => 'Bahay kubo, front right',
        'kubo-3' => 'Bahay kubo, back left',
        'kubo-4' => 'Bahay kubo, back right',
        'function-hall' => 'Function hall',
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::SPOTS);
    }

    public static function label(?string $spot): ?string
    {
        return $spot === null ? null : (self::SPOTS[$spot] ?? null);
    }
}
