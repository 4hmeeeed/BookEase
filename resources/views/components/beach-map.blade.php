{{--
    Labnasan's beach as the owner laid it out (Admin → Beach map): the sea along
    the top, buildings and landmarks where the owner placed them. A two-storey
    bahay kubo shows each floor as its own unit. $places comes from
    App\Services\BeachMapService.

    mode="guest": units link to their page; with dates they read Free/Booked.
    mode="staff": today's status; occupied units link to the booking.
--}}
@props(['places', 'mode' => 'guest', 'title' => 'Map of Labnasan Resort'])

@php
    // Fill / stroke / caption per status. Classes are written out in full so Tailwind keeps them.
    $styles = [
        'guest' => [
            null => ['fill-lagoon-100', 'stroke-lagoon-800', null],
            'free' => ['fill-lagoon-200', 'stroke-lagoon-800', 'Free'],
            'booked' => ['fill-sand-100', 'stroke-gray-400', 'Booked'],
        ],
        'staff' => [
            'free' => ['fill-white', 'stroke-lagoon-700', 'Free'],
            'arriving' => ['fill-lagoon-300', 'stroke-lagoon-800', 'Arriving'],
            'in_house' => ['fill-ocean-300', 'stroke-ocean-800', 'In house'],
            'departing' => ['fill-sand-300', 'stroke-sand-700', 'Due out'],
        ],
    ][$mode];

    $empty = ['fill-transparent', 'stroke-sand-500', null];

    /** [fill, stroke, caption, label for screen readers] for one floor's spot */
    $look = function (array $spot, ?string $floorName) use ($mode, $styles, $empty) {
        $cottage = $spot['cottage'];
        if (! $cottage) {
            return [...$empty, null];
        }
        [$fill, $stroke, $caption] = $styles[$spot['status']] ?? $styles[array_key_first($styles)];
        if ($mode === 'guest' && $caption === null) {
            $caption = \App\Support\Money::format($cottage->price_per_night).'/night';
        }
        $label = $cottage->name.($floorName ? ', '.$floorName : '').($caption ? ', '.$caption : '')
            .($spot['booking'] ? ' ('.$spot['booking']->user->name.', '.$spot['booking']->reference_code.')' : '')
            .($mode === 'guest' ? '. Open this unit' : ($spot['url'] ? '. Open the booking' : ''));

        return [$fill, $stroke, $caption, $label];
    };
@endphp

<div {{ $attributes->merge(['class' => 'overflow-x-auto rounded-2xl border border-lagoon-950/10 bg-cream-deep']) }}>
    <svg viewBox="0 0 820 460" class="block h-auto w-full min-w-[620px]" role="group" aria-label="{{ $title }}">
        <x-beach-map-ground />

        @foreach ($places as $entry)
            @php
                $place = $entry['place'];
                [$w, $h] = $place->size();
                [$x, $y] = [$place->x - $w / 2, $place->y - $h / 2];
                $units = $entry['units'];
                $anyUnit = collect($units)->contains(fn ($s) => $s['cottage'] !== null);
            @endphp

            @switch($place->kind)
                @case('landmark')
                    <g aria-hidden="true">
                        <ellipse cx="{{ $place->x }}" cy="{{ $place->y }}" rx="{{ $w / 2 }}" ry="{{ $h / 2 }}" class="fill-sand-100 stroke-gray-500" stroke-width="1.5" />
                        <path d="M{{ $x + 10 }} {{ $place->y + 8 }}C{{ $x + 22 }} {{ $y + $h - 4 }} {{ $x + $w - 22 }} {{ $y + $h - 4 }} {{ $x + $w - 10 }} {{ $place->y + 8 }}" fill="none" class="stroke-gray-500" stroke-width="1.2" />
                        <circle cx="{{ $place->x }}" cy="{{ $place->y - 4 }}" r="5" class="fill-gray-500" />
                        <text x="{{ $place->x }}" y="{{ $y + $h + 17 }}" text-anchor="middle" class="fill-gray-600 font-serif italic" font-size="13">{{ \Illuminate\Support\Str::limit($place->label, 26) }}</text>
                    </g>
                    @break

                @case('kubo')
                    {{-- Two-storey bahay kubo: the upper floor (roof and top storey) and the ground floor are separate units. --}}
                    @php
                        $floorsDrawn = [
                            2 => ['d' => "M{$x} ".($y + 32)."L".($x + $w / 2)." {$y}L".($x + $w)." ".($y + 32)."V".($y + 62)."H{$x}Z"],
                            1 => ['d' => "M{$x} ".($y + 62)."H".($x + $w)."V".($y + $h)."H{$x}Z"],
                        ];
                        $lineY = $y + $h + 16;
                    @endphp
                    @foreach ($floorsDrawn as $floor => $shape)
                        @php
                            $spot = $units[$floor] ?? ['cottage' => null, 'status' => null, 'url' => null, 'booking' => null];
                            [$fill, $stroke, $caption, $label] = $look($spot, \App\Models\MapPlace::floorName($floor));
                        @endphp
                        @if ($spot['cottage'] && $spot['url'])
                            <a href="{{ $spot['url'] }}" aria-label="{{ $label }}" class="group outline-none [transform-box:fill-box] transition-transform duration-300 ease-out hover:-translate-y-0.5 focus-visible:-translate-y-0.5">
                        @else
                            <g @if ($spot['cottage']) role="img" aria-label="{{ $label }}" @else aria-hidden="true" @endif>
                        @endif
                            @if ($label)<title>{{ $label }}</title>@endif
                            <path d="{{ $shape['d'] }}" class="{{ $fill }} {{ $stroke }} group-hover:brightness-95" stroke-width="1.6" stroke-linejoin="round" @if (! $spot['cottage']) stroke-dasharray="4 3" @endif />
                            @if ($floor === 2)
                                <path d="M{{ $x }} {{ $y + 32 }}H{{ $x + $w }}" class="{{ $stroke }}" stroke-width="1" opacity=".6" />
                                <rect x="{{ $x + 12 }}" y="{{ $y + 40 }}" width="14" height="12" class="{{ $stroke }} fill-none" stroke-width="1" opacity=".6" />
                                <rect x="{{ $x + $w - 26 }}" y="{{ $y + 40 }}" width="14" height="12" class="{{ $stroke }} fill-none" stroke-width="1" opacity=".6" />
                            @else
                                <rect x="{{ $x + $w / 2 - 8 }}" y="{{ $y + $h - 24 }}" width="16" height="24" class="{{ $stroke }} fill-none" stroke-width="1" opacity=".7" />
                            @endif
                        @if ($spot['cottage'] && $spot['url'])
                            </a>
                        @else
                            </g>
                        @endif
                    @endforeach

                    {{-- Names under the kubo, upper floor first, as the building reads. --}}
                    @if (! $anyUnit)
                        <text x="{{ $place->x }}" y="{{ $lineY }}" text-anchor="middle" font-size="12.5" class="fill-sand-700 font-serif italic" aria-hidden="true">{{ $place->kindName() }}</text>
                    @else
                        @foreach ([2, 1] as $floor)
                            @php
                                $spot = $units[$floor] ?? null;
                                if (! $spot || ! $spot['cottage']) continue;
                                [, , $caption] = $look($spot, null);
                            @endphp
                            {{-- Floor and rate on their own lines: together they ran wider than the gap to the next kubo. --}}
                            <g aria-hidden="true">
                                <text x="{{ $place->x }}" y="{{ $lineY }}" text-anchor="middle" font-size="12" class="fill-lagoon-950 font-serif font-semibold">{{ \Illuminate\Support\Str::limit($spot['cottage']->name, 19) }}</text>
                                <text x="{{ $place->x }}" y="{{ $lineY + 12 }}" text-anchor="middle" font-size="9.5" class="fill-gray-500 font-sans font-semibold uppercase tracking-wider">{{ ucfirst(\App\Models\MapPlace::floorName($floor)) }}</text>
                                @if ($caption)
                                    <text x="{{ $place->x }}" y="{{ $lineY + 23 }}" text-anchor="middle" font-size="9.5"
                                          @class(['font-sans font-semibold uppercase tracking-wider', 'fill-gray-500' => $spot['status'] === 'booked', 'fill-lagoon-700' => $spot['status'] !== 'booked'])>{{ $caption }}</text>
                                @endif
                            </g>
                            @php $lineY += $caption ? 39 : 28; @endphp
                        @endforeach
                    @endif
                    @break

                @default
                    {{-- A single-unit building: cottage or function hall. --}}
                    @php
                        $spot = $units[1] ?? ['cottage' => null, 'status' => null, 'url' => null, 'booking' => null];
                        [$fill, $stroke, $caption, $label] = $look($spot, null);
                        $cottage = $spot['cottage'];
                        $hall = $place->kind === 'hall';
                        $name = $cottage ? \Illuminate\Support\Str::limit($cottage->name, $hall ? 30 : 21) : $place->kindName();
                        // Label placement: right of a cottage, inside the hall.
                        [$lx, $ly, $anchor] = $hall ? [$place->x, $place->y + 2, 'middle'] : [$x + $w + 10, $y + 17, 'start'];
                    @endphp
                    @if ($cottage && $spot['url'])
                        <a href="{{ $spot['url'] }}" aria-label="{{ $label }}"
                           class="group outline-none [transform-box:fill-box] transition-transform duration-300 ease-out hover:-translate-y-1 focus-visible:-translate-y-1">
                    @else
                        <g @if (! $cottage) aria-hidden="true" @else role="img" aria-label="{{ $label }}" @endif>
                    @endif
                        @if ($label)<title>{{ $label }}</title>@endif

                        @if ($hall)
                            <rect x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $h }}" rx="4" class="{{ $fill }} {{ $stroke }}" stroke-width="1.8" @if (! $cottage) stroke-dasharray="5 4" @endif />
                            <rect x="{{ $x + 6 }}" y="{{ $y + 6 }}" width="{{ $w - 12 }}" height="{{ $h - 12 }}" rx="2" class="{{ $stroke }} fill-none" stroke-width="0.6" opacity=".5" />
                        @else
                            <rect x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $h }}" rx="3" class="{{ $fill }} {{ $stroke }}" stroke-width="1.6" @if (! $cottage) stroke-dasharray="4 3" @endif />
                            {{-- hip roof seen from above --}}
                            <path d="M{{ $x }} {{ $y }}L{{ $x + $w }} {{ $y + $h }}M{{ $x + $w }} {{ $y }}L{{ $x }} {{ $y + $h }}" class="{{ $stroke }}" stroke-width="0.7" opacity=".55" />
                        @endif

                        <text x="{{ $lx }}" y="{{ $ly }}" text-anchor="{{ $anchor }}" font-size="{{ $hall ? 15 : 12.5 }}"
                              @class(['font-serif', 'fill-lagoon-950 font-semibold group-hover:fill-lagoon-700' => $cottage, 'fill-sand-700 italic' => ! $cottage])>{{ $name }}</text>
                        @if ($caption)
                            <text x="{{ $lx }}" y="{{ $ly + 14 }}" text-anchor="{{ $anchor }}" font-size="10.5"
                                  @class(['font-sans font-semibold uppercase tracking-wider',
                                          'fill-gray-500' => $spot['status'] === 'booked',
                                          'fill-lagoon-700' => $spot['status'] !== 'booked'])>{{ $caption }}</text>
                        @endif

                    @if ($cottage && $spot['url'])
                        </a>
                    @else
                        </g>
                    @endif
            @endswitch
        @endforeach
    </svg>
</div>
