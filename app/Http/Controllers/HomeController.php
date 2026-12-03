<?php

namespace App\Http\Controllers;

use App\Models\Cottage;
use App\Services\AvailabilityService;
use App\Services\BeachMapService;
use App\Support\Money;
use Illuminate\View\View;

/**
 * Landing page. Shows live units and rates straight from the cottages table,
 * so the page never advertises a unit or price the resort doesn't have, and
 * the beach map exactly as the owner laid it out (the same one as the
 * Cottages page) once units are pinned to it.
 */
class HomeController extends Controller
{
    public function __invoke(AvailabilityService $availability, BeachMapService $map): View
    {
        $cottages = Cottage::query()->active()->nightly()->orderBy('price_per_night')->orderBy('name')->get();

        return view('welcome', [
            'cottages' => $cottages->take(5),
            'unitCount' => $cottages->count(),
            'fromRate' => $cottages->isEmpty() ? null : Money::format((string) $cottages->first()->price_per_night),
            'maxGuests' => $cottages->max('capacity'),
            'beachMap' => $map->hasPlacedUnits() ? $map->forGuests() : null,
            ...$availability->pickerLimits(),
        ]);
    }
}
