{{--
    Labnasan's beach, redrawn from the owner's sketch (beach-layout/) as a chart:
    sea along the top, the cottage row on the left with the function hall below
    it, the karaoke stage in the middle, and four two-storey bahay kubo on the
    right. $spots comes from App\Services\BeachMapService.

    mode="guest": spots link to the unit's page; with dates they read Free/Booked.
    mode="staff": today's status; occupied spots link to the booking.
--}}
@props(['spots', 'mode' => 'guest', 'title' => 'Map of Labnasan Resort'])

@php
    // Spot geometry on a 820 × 460 board.
    $row = fn (int $i) => ['shape' => 'cottage', 'x' => 80, 'y' => 122 + $i * 44, 'w' => 58, 'h' => 38];
    $kubo = fn (int $x, int $y) => ['shape' => 'kubo', 'x' => $x, 'y' => $y, 'w' => 70, 'h' => 100];
    $geometry = [
        'cottage-1' => $row(0), 'cottage-2' => $row(1), 'cottage-3' => $row(2), 'cottage-4' => $row(3),
        'kubo-1' => $kubo(520, 128), 'kubo-2' => $kubo(660, 128),
        'kubo-3' => $kubo(520, 288), 'kubo-4' => $kubo(660, 288),
        'function-hall' => ['shape' => 'hall', 'x' => 60, 'y' => 318, 'w' => 250, 'h' => 92],
    ];
    $generic = ['cottage' => 'Cottage', 'kubo' => 'Bahay kubo', 'hall' => 'Function hall'];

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

    $describe = function (array $spot) use ($mode, $styles) {
        $cottage = $spot['cottage'];
        [$fill, $stroke, $caption] = $styles[$spot['status']] ?? $styles[array_key_first($styles)];
        if ($mode === 'guest' && $caption === null) {
            $caption = \App\Support\Money::format($cottage->price_per_night).'/night';
        }

        return [$fill, $stroke, $caption];
    };
@endphp

<div {{ $attributes->merge(['class' => 'overflow-x-auto rounded-2xl border border-lagoon-950/10 bg-cream-deep']) }}>
    <svg viewBox="0 0 820 460" class="block h-auto w-full min-w-[620px]" role="group" aria-label="{{ $title }}">
        {{-- Sand, with a faint chart grid --}}
        <defs>
            <pattern id="beach-map-grid" width="40" height="40" patternUnits="userSpaceOnUse">
                <path d="M40 0H0V40" fill="none" class="stroke-sand-200" stroke-width="0.6" />
            </pattern>
        </defs>
        <rect width="820" height="460" class="fill-cream-deep" />
        <rect width="820" height="460" fill="url(#beach-map-grid)" />

        {{-- The sea along the top, with a foam line and a depth contour --}}
        <g aria-hidden="true">
            <path d="M0 0H820V84C742 98 688 76 600 88S430 100 340 86 150 98 0 88Z" class="fill-ocean-300" />
            <path d="M0 0H820V58C720 70 650 50 560 62S380 72 300 58 120 70 0 60Z" class="fill-ocean-400/60" />
            <path d="M0 26C140 36 260 22 400 32S660 40 820 28" fill="none" class="stroke-ocean-100" stroke-width="1" stroke-dasharray="2 6" />
            <path d="M0 88C150 98 250 86 340 86S520 100 600 88 742 98 820 84" fill="none" class="stroke-white" stroke-width="2.5" stroke-linecap="round" />
            <text x="410" y="40" text-anchor="middle" class="fill-white font-serif italic" font-size="17" letter-spacing="6">THE SEA</text>
        </g>

        {{-- Karaoke stage: a landmark, not bookable --}}
        <g aria-hidden="true" transform="translate(28 0)">
            <ellipse cx="330" cy="200" rx="54" ry="46" class="fill-sand-100 stroke-gray-500" stroke-width="1.5" />
            <path d="M282 214C300 236 360 236 378 214" fill="none" class="stroke-gray-500" stroke-width="1.5" />
            <circle cx="330" cy="190" r="6" class="fill-gray-500" />
            <path d="M330 196V206" class="stroke-gray-500" stroke-width="2" />
            <text x="330" y="268" text-anchor="middle" class="fill-gray-600 font-serif italic" font-size="13">Karaoke stage</text>
        </g>

        @foreach ($geometry as $key => $g)
            @php
                $spot = $spots[$key] ?? ['cottage' => null, 'status' => null, 'url' => null, 'booking' => null];
                $cottage = $spot['cottage'];
                [$fill, $stroke, $caption] = $cottage ? $describe($spot) : ['fill-transparent', 'stroke-sand-500', null];
                $name = $cottage ? \Illuminate\Support\Str::limit($cottage->name, $g['shape'] === 'hall' ? 30 : 21) : $generic[$g['shape']];
                [$x, $y, $w, $h] = [$g['x'], $g['y'], $g['w'], $g['h']];

                // Label placement: right of the cottage row, under the kubo, inside the hall.
                [$lx, $ly, $anchor] = match ($g['shape']) {
                    'cottage' => [$x + $w + 10, $y + 17, 'start'],
                    'kubo' => [$x + $w / 2, $y + $h + 18, 'middle'],
                    'hall' => [$x + $w / 2, $y + $h / 2 + 2, 'middle'],
                };
                $label = $cottage
                    ? $cottage->name.($caption ? ', '.$caption : '')
                        .($spot['booking'] ? ' ('.$spot['booking']->user->name.', '.$spot['booking']->reference_code.')' : '')
                        .($mode === 'guest' ? '. Open this unit' : ($spot['url'] ? '. Open the booking' : ''))
                    : null;
            @endphp

            @if ($cottage && $spot['url'])
                <a href="{{ $spot['url'] }}" aria-label="{{ $label }}"
                   class="group outline-none [transform-box:fill-box] transition-transform duration-300 ease-out hover:-translate-y-1 focus-visible:-translate-y-1">
            @else
                <g @if (! $cottage) aria-hidden="true" @else role="img" aria-label="{{ $label }}" @endif>
            @endif
                @if ($label)
                    <title>{{ $label }}</title>
                @endif

                @switch($g['shape'])
                    @case('cottage')
                        <rect x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $h }}" rx="3" class="{{ $fill }} {{ $stroke }}" stroke-width="1.6" @if (! $cottage) stroke-dasharray="4 3" @endif />
                        {{-- hip roof seen from above --}}
                        <path d="M{{ $x }} {{ $y }}L{{ $x + $w }} {{ $y + $h }}M{{ $x + $w }} {{ $y }}L{{ $x }} {{ $y + $h }}" class="{{ $stroke }}" stroke-width="0.7" opacity=".55" />
                        @break
                    @case('kubo')
                        {{-- two-storey bahay kubo: roof, upper floor line, door --}}
                        <path d="M{{ $x }} {{ $y + 32 }}L{{ $x + $w / 2 }} {{ $y }}L{{ $x + $w }} {{ $y + 32 }}V{{ $y + $h }}H{{ $x }}Z" class="{{ $fill }} {{ $stroke }}" stroke-width="1.6" stroke-linejoin="round" @if (! $cottage) stroke-dasharray="4 3" @endif />
                        <path d="M{{ $x }} {{ $y + 32 }}H{{ $x + $w }}M{{ $x }} {{ $y + 62 }}H{{ $x + $w }}" class="{{ $stroke }}" stroke-width="1" opacity=".6" />
                        <rect x="{{ $x + $w / 2 - 8 }}" y="{{ $y + $h - 24 }}" width="16" height="24" class="{{ $stroke }} fill-none" stroke-width="1" opacity=".7" />
                        @break
                    @case('hall')
                        <rect x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $h }}" rx="4" class="{{ $fill }} {{ $stroke }}" stroke-width="1.8" @if (! $cottage) stroke-dasharray="5 4" @endif />
                        <rect x="{{ $x + 6 }}" y="{{ $y + 6 }}" width="{{ $w - 12 }}" height="{{ $h - 12 }}" rx="2" class="{{ $stroke }} fill-none" stroke-width="0.6" opacity=".5" />
                        @break
                @endswitch

                <text x="{{ $lx }}" y="{{ $ly }}" text-anchor="{{ $anchor }}" font-size="{{ $g['shape'] === 'hall' ? 15 : 12.5 }}"
                      @class(['font-serif', 'fill-lagoon-950 font-semibold group-hover:fill-lagoon-700' => $cottage, 'fill-sand-700 italic' => ! $cottage])>{{ $name }}</text>
                @if ($caption)
                    <text x="{{ $lx }}" y="{{ $ly + 14 }}" text-anchor="{{ $anchor }}" font-size="10.5"
                          @class(['font-sans font-semibold uppercase tracking-wider',
                                  'fill-gray-500' => in_array($spot['status'], ['booked'], true),
                                  'fill-lagoon-700' => ! in_array($spot['status'], ['booked'], true)])>{{ $caption }}</text>
                @endif

            @if ($cottage && $spot['url'])
                </a>
            @else
                </g>
            @endif
        @endforeach
    </svg>
</div>
