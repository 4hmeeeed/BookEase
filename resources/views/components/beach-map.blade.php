{{--
    Labnasan's beach as the owner laid it out (Admin → Beach map), painted like
    a resort's own map: the sea along the top, palms on the sand, and every
    building where the owner placed it, seen from the front and a little above.
    A two-storey bahay kubo shows each floor as its own unit. $places comes
    from App\Services\BeachMapService. The beach is x-beach-map-ground and the
    buildings x-beach-map-art, both shared with the owner's editor.

    mode="guest": units link to their page; with dates, free units stand on a
    lagoon-green plot and booked ones fade.
    mode="staff": today's status as a coloured plot under the unit; occupied
    units link to the booking.

    Drawn in layers so nothing hides a name: status plots, shadows, buildings
    (front ones over the ones behind), then names and rates.
--}}
@props(['places', 'mode' => 'guest', 'title' => 'Map of Labnasan Resort'])

@php
    // Plot under the unit (fill, stroke) and caption, per status. Classes are written out in full so Tailwind keeps them.
    $statuses = [
        'guest' => [
            'free' => ['fill-lagoon-300/60', 'stroke-lagoon-600', 'Free'],
            'booked' => [null, null, 'Booked'],
        ],
        'staff' => [
            'free' => [null, null, 'Free'],
            'arriving' => ['fill-lagoon-300/70', 'stroke-lagoon-700', 'Arriving'],
            'in_house' => ['fill-ocean-300/70', 'stroke-ocean-700', 'In house'],
            'departing' => ['fill-sand-400/60', 'stroke-sand-700', 'Due out'],
        ],
    ][$mode];

    $noUnit = ['cottage' => null, 'status' => null, 'url' => null, 'booking' => null];

    /** One floor's spot: its plot, whether it fades, its caption, and its label for screen readers. */
    $look = function (array $spot, ?string $floorName) use ($mode, $statuses) {
        $cottage = $spot['cottage'];
        if (! $cottage) {
            return ['plot' => null, 'faded' => false, 'caption' => null, 'label' => null];
        }
        [$fill, $stroke, $caption] = $statuses[$spot['status']] ?? [null, null, null];
        if ($mode === 'guest' && $caption === null) {
            $caption = \App\Support\Money::format($cottage->price_per_night).'/night';
        }
        $label = $cottage->name.($floorName ? ', '.$floorName : '').($caption ? ', '.$caption : '')
            .($spot['booking'] ? ' ('.$spot['booking']->user->name.', '.$spot['booking']->reference_code.')' : '')
            .($mode === 'guest' ? '. Open this unit' : ($spot['url'] ? '. Open the booking' : ''));

        return ['plot' => $fill ? [$fill, $stroke] : null, 'faded' => $spot['status'] === 'booked', 'caption' => $caption, 'label' => $label];
    };

    // Each place, back to front. A floor's area is [x, y, width, height] in the
    // building's own box: its plot and its keyboard-focus ring.
    $drawn = collect($places)
        ->sortBy(fn (array $entry) => $entry['place']->y + $entry['place']->size()[1] / 2)
        ->map(function (array $entry) use ($look, $noUnit) {
            $place = $entry['place'];
            [$w, $h] = $place->size();
            $areas = match ($place->kind) {
                'kubo' => [2 => [-10, -7, 90, 70], 1 => [-2, 63, 74, 44]],
                'landmark' => [],
                default => [1 => [-6, -3, $w + 12, $h + 5]], // the cottage row stands 44 apart: plots mustn't overlap
            };
            $floors = [];
            foreach ($areas as $floor => $area) {
                $spot = $entry['units'][$floor] ?? $noUnit;
                $floors[$floor] = ['spot' => $spot, 'area' => $area]
                    + $look($spot, $place->kind === 'kubo' ? \App\Models\MapPlace::floorName($floor) : null);
            }

            return [
                'place' => $place, 'w' => $w, 'h' => $h,
                'x' => $place->x - $w / 2, 'y' => $place->y - $h / 2,
                'floors' => $floors,
                'faded' => $floors !== [] && collect($floors)->every(fn (array $f) => $f['faded']),
            ];
        })
        ->values();

    $palms = \App\Models\MapPlace::palmsClearOf($drawn->pluck('place'));
@endphp

<div {{ $attributes->merge(['class' => 'overflow-x-auto rounded-2xl border border-lagoon-950/10 bg-sand-100']) }}>
    <svg viewBox="0 0 820 460" class="block h-auto w-full min-w-[620px]" role="group" aria-label="{{ $title }}">
        <x-beach-map-ground :palms="$palms" />

        {{-- Status plots on the sand --}}
        <g aria-hidden="true">
            @foreach ($drawn as $d)
                @foreach ($d['floors'] as $f)
                    @if ($f['plot'])
                        <rect x="{{ $d['x'] + $f['area'][0] }}" y="{{ $d['y'] + $f['area'][1] }}" width="{{ $f['area'][2] }}" height="{{ $f['area'][3] }}" rx="8"
                              class="{{ $f['plot'][0] }} {{ $f['plot'][1] }}" stroke-width="1.5" />
                    @endif
                @endforeach
            @endforeach
        </g>

        {{-- Shadows --}}
        <g aria-hidden="true">
            @foreach ($drawn as $d)
                <g transform="translate({{ $d['x'] }} {{ $d['y'] }})" @if ($d['faded']) opacity=".45" @endif>
                    <x-beach-map-art :kind="$d['place']->kind" part="shadow" />
                </g>
            @endforeach
        </g>

        {{-- Buildings, back to front; each unit is a link --}}
        @foreach ($drawn as $d)
            @php $place = $d['place']; @endphp
            @if ($d['floors'] === [])
                <g transform="translate({{ $d['x'] }} {{ $d['y'] }})" aria-hidden="true">
                    <x-beach-map-art :kind="$place->kind" />
                </g>
            @endif
            @foreach ($d['floors'] as $floor => $f)
                @php
                    $part = $place->kind === 'kubo' ? ($floor === 2 ? 'upper' : 'ground') : 'all';
                    $link = $f['spot']['cottage'] && $f['spot']['url'];
                    [$ax, $ay, $aw, $ah] = $f['area'];
                @endphp
                @if ($link)
                    <a href="{{ $f['spot']['url'] }}" aria-label="{{ $f['label'] }}"
                       class="group outline-none [transform-box:fill-box] transition-transform duration-300 ease-out hover:-translate-y-1 focus-visible:-translate-y-1">
                @else
                    <g @if ($f['label']) role="img" aria-label="{{ $f['label'] }}" @else aria-hidden="true" @endif>
                @endif
                    @if ($f['label'])<title>{{ $f['label'] }}</title>@endif
                    <g transform="translate({{ $d['x'] }} {{ $d['y'] }})">
                        <g @if ($f['faded']) opacity=".45" @endif>
                            <x-beach-map-art :kind="$place->kind" :part="$part" />
                        </g>
                        @if ($link)
                            @if ($place->kind === 'cottage')
                                {{-- the name beside a cottage opens it too --}}
                                <rect x="{{ $d['w'] + 4 }}" y="-2" width="140" height="{{ $d['h'] + 4 }}" fill="transparent" />
                            @endif
                            <rect x="{{ $ax }}" y="{{ $ay }}" width="{{ $aw }}" height="{{ $ah }}" rx="8" fill="none" stroke-width="2" stroke-dasharray="5 3"
                                  class="stroke-lagoon-800 opacity-0 transition-opacity group-focus-visible:opacity-100" />
                        @endif
                    </g>
                @if ($link)
                    </a>
                @else
                    </g>
                @endif
            @endforeach
        @endforeach

        {{-- Names and rates, over everything, haloed against the sand --}}
        <g aria-hidden="true" class="pointer-events-none" stroke="#f7efdf" stroke-width="3.5" stroke-linejoin="round" paint-order="stroke">
            @foreach ($drawn as $d)
                @php
                    $place = $d['place'];
                    $unitCaption = fn (array $f) => ['font-sans font-semibold', 'fill-gray-500' => $f['spot']['status'] === 'booked', 'fill-lagoon-700' => $f['spot']['status'] !== 'booked'];
                @endphp
                @switch($place->kind)
                    @case('landmark')
                        <text x="{{ $place->x }}" y="{{ $d['y'] + $d['h'] + 17 }}" text-anchor="middle" font-size="13" class="fill-gray-700 font-serif italic">{{ \Illuminate\Support\Str::limit($place->label, 26) }}</text>
                        @break

                    @case('kubo')
                        {{-- under the kubo, upper floor first, as the building reads --}}
                        @php $lineY = $d['y'] + $d['h'] + 18; @endphp
                        @if (collect($d['floors'])->every(fn (array $f) => ! $f['spot']['cottage']))
                            <text x="{{ $place->x }}" y="{{ $lineY }}" text-anchor="middle" font-size="12.5" class="fill-sand-700 font-serif italic">{{ $place->kindName() }}</text>
                        @endif
                        @foreach ([2, 1] as $floor)
                            @php $f = $d['floors'][$floor]; @endphp
                            @continue(! $f['spot']['cottage'])
                            {{-- Floor and rate on their own lines: together they ran wider than the gap to the next kubo. --}}
                            <text x="{{ $place->x }}" y="{{ $lineY }}" text-anchor="middle" font-size="12" class="fill-lagoon-950 font-serif font-semibold">{{ \Illuminate\Support\Str::limit($f['spot']['cottage']->name, 19) }}</text>
                            <text x="{{ $place->x }}" y="{{ $lineY + 12 }}" text-anchor="middle" font-size="9.5" class="fill-gray-600 font-sans">{{ ucfirst(\App\Models\MapPlace::floorName($floor)) }}</text>
                            @if ($f['caption'])
                                <text x="{{ $place->x }}" y="{{ $lineY + 23 }}" text-anchor="middle" font-size="9.5" @class($unitCaption($f))>{{ $f['caption'] }}</text>
                            @endif
                            @php $lineY += $f['caption'] ? 39 : 28; @endphp
                        @endforeach
                        @break

                    @default
                        {{-- beside a cottage; on the roof of the hall --}}
                        @php
                            $f = $d['floors'][1];
                            $cottage = $f['spot']['cottage'];
                            $hall = $place->kind === 'hall';
                            [$lx, $ly] = $hall ? [$place->x, $d['y'] + 44] : [$d['x'] + $d['w'] + 10, $d['y'] + 15];
                        @endphp
                        @if ($hall)
                            {{-- painted on the iron roof, so no halo --}}
                            <text x="{{ $lx }}" y="{{ $ly }}" text-anchor="middle" font-size="15" stroke="none" class="fill-cream font-serif italic">{{ $cottage ? \Illuminate\Support\Str::limit($cottage->name, 30) : $place->kindName() }}</text>
                            @if ($f['caption'])
                                <text x="{{ $lx }}" y="{{ $ly + 14 }}" text-anchor="middle" font-size="10.5" stroke="none" class="fill-lagoon-100 font-sans font-semibold">{{ $f['caption'] }}</text>
                            @endif
                        @else
                            <text x="{{ $lx }}" y="{{ $ly }}" text-anchor="start" font-size="12.5"
                                  @class(['font-serif', 'fill-lagoon-950 font-semibold' => $cottage, 'fill-sand-700 italic' => ! $cottage])>{{ $cottage ? \Illuminate\Support\Str::limit($cottage->name, 21) : $place->kindName() }}</text>
                            @if ($f['caption'])
                                <text x="{{ $lx }}" y="{{ $ly + 14 }}" text-anchor="start" font-size="10.5" @class($unitCaption($f))>{{ $f['caption'] }}</text>
                            @endif
                        @endif
                @endswitch
            @endforeach
        </g>
    </svg>
</div>
