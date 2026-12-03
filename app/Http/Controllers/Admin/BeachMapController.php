<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BeachMapRequest;
use App\Models\Cottage;
use App\Models\MapPlace;
use App\Services\BeachMapService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** The owner lays out the beach map: places, and which unit is on each floor. */
class BeachMapController extends Controller
{
    public function __construct(private readonly BeachMapService $map) {}

    public function edit(): View
    {
        return view('admin.beach-map.edit', [
            'places' => $this->map->layout(),
            'units' => Cottage::orderBy('name')->get(['id', 'name', 'type', 'is_active'])
                ->map(fn (Cottage $c) => ['id' => $c->id, 'name' => $c->name, 'type' => $c->type->label(), 'listed' => $c->is_active])
                ->all(),
            'kinds' => collect(MapPlace::KINDS)->map(fn (array $k) => ['name' => $k[0], 'floors' => $k[1], 'w' => $k[2], 'h' => $k[3]])->all(),
            'board' => ['w' => MapPlace::BOARD_WIDTH, 'h' => MapPlace::BOARD_HEIGHT, 'shore' => MapPlace::SHORE_Y, 'labelMax' => MapPlace::LABEL_MAX, 'maxPlaces' => BeachMapRequest::MAX_PLACES,
                'palms' => MapPlace::PALMS, 'labelRoom' => MapPlace::LABEL_ROOM],
        ]);
    }

    public function update(BeachMapRequest $request): RedirectResponse
    {
        $this->map->saveLayout($request->validated('places'));

        return redirect()->route('admin.beach-map.edit')->with('status', 'The beach map was saved.');
    }
}
