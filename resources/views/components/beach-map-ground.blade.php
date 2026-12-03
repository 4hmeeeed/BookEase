{{--
    The beach under the map, on an 820 × 460 board, painted the way a resort's
    own map would be: open water along the top shading to shallows, a banca out
    at sea, surf and wet sand at the shore, grainy sand, grass along the inland
    edge, and coconut palms. Sun from the upper left, so shadows fall to the
    lower right.

    Also holds what the buildings (x-beach-map-art) and palms share: the sand,
    sea and roof textures and the palm crown, by id (bm-…).

    $palms: [index => [x, y, scale, turn, lean]] from App\Models\MapPlace::PALMS.
    The guests' map passes only the palms clear of every building; the owner's
    editor ($editor) passes them all and shows each while it is clear.
--}}
@props(['palms' => [], 'editor' => false])

@php
    // One frond of the crown, from the centre out at $deg degrees.
    $frond = function (float $deg, float $len, float $wide): string {
        $r = deg2rad($deg);
        $at = fn (float $x, float $y) => round($x * cos($r) - $y * sin($r), 1).' '.round($x * sin($r) + $y * cos($r), 1);

        return 'M0 0Q'.$at($len * 0.45, -$wide).' '.$at($len, $wide * 0.45).'Q'.$at($len * 0.55, $wide).' 0 0Z';
    };
    $outer = [[0, 19], [40, 17], [81, 20], [121, 17], [160, 19], [201, 18], [242, 20], [282, 17], [321, 19]];
    $crown = collect($outer)->map(fn ($f) => $frond($f[0], $f[1], 5.2))->join('');
    $ribs = collect($outer)->map(fn ($f) => 'M0 0L'.round($f[1] * 0.8 * cos(deg2rad($f[0] + 5)), 1).' '.round($f[1] * 0.8 * sin(deg2rad($f[0] + 5)), 1))->join('');
    $heart = collect([22, 96, 168, 238, 308])->map(fn ($d) => $frond($d, 11.5, 3.8))->join('');

    // The waterline, east to west; the sea lies above it.
    $waterline = 'C742 98 688 76 600 88S430 100 340 86 150 98 0 88';
    $sea = "M0 0H820V84{$waterline}Z";
    $surf = "M820 84{$waterline}";
@endphp

<defs>
    <linearGradient id="bm-sea" x1="0" y1="0" x2="0" y2="100" gradientUnits="userSpaceOnUse">
        <stop offset="0" stop-color="#2b74b4" />
        <stop offset=".45" stop-color="#3d8fcb" />
        <stop offset=".8" stop-color="#5fb2c8" />
        <stop offset="1" stop-color="#8fd3c6" />
    </linearGradient>
    <linearGradient id="bm-sand" x1="0" y1="90" x2="0" y2="460" gradientUnits="userSpaceOnUse">
        <stop offset="0" stop-color="#efdfbf" />
        <stop offset=".4" stop-color="#f5ead3" />
        <stop offset="1" stop-color="#f2e5c9" />
    </linearGradient>
    <pattern id="bm-grain" width="23" height="19" patternUnits="userSpaceOnUse">
        <circle cx="3" cy="4" r=".8" fill="#a4723c" opacity=".22" />
        <circle cx="14" cy="2" r=".6" fill="#845a33" opacity=".18" />
        <circle cx="19" cy="11" r=".9" fill="#bf8c4c" opacity=".2" />
        <circle cx="8" cy="14" r=".6" fill="#845a33" opacity=".16" />
        <circle cx="12" cy="9" r=".6" fill="#fff" opacity=".7" />
        <circle cx="21" cy="17" r=".5" fill="#fff" opacity=".6" />
    </pattern>
    <pattern id="bm-swell" width="64" height="26" patternUnits="userSpaceOnUse">
        <path d="M4 8q5-4 10 0M38 20q5-4 10 0" fill="none" stroke="#fff" stroke-width="1" stroke-linecap="round" opacity=".35" />
    </pattern>
    {{-- roofs and walls --}}
    <pattern id="bm-thatch" width="6" height="4" patternUnits="userSpaceOnUse">
        <path d="M0 3.5q1.5-1.4 3 0t3 0" fill="none" stroke="#6b4a2e" stroke-width=".6" opacity=".35" />
    </pattern>
    <pattern id="bm-sawali" width="6" height="6" patternUnits="userSpaceOnUse">
        <path d="M0 0h3v3H0zM3 3h3v3H3z" fill="#bf8c4c" opacity=".28" />
    </pattern>
    <pattern id="bm-slats" width="4" height="10" patternUnits="userSpaceOnUse">
        <path d="M.5 0v10" stroke="#845a33" stroke-width=".7" opacity=".35" />
    </pattern>
    <pattern id="bm-iron" width="5" height="10" patternUnits="userSpaceOnUse">
        <path d="M1 0v10" stroke="#fff" stroke-width=".8" opacity=".18" />
    </pattern>
    <pattern id="bm-planks" width="8" height="4" patternUnits="userSpaceOnUse">
        <path d="M0 3.6H8" stroke="#a4723c" stroke-width=".6" opacity=".55" />
    </pattern>
    {{-- a coconut palm's crown from above; bm-crown alone is its shadow --}}
    <path id="bm-crown" d="{{ $crown }}" />
    <g id="bm-palm">
        <use href="#bm-crown" fill="#58713c" />
        <path d="{{ $ribs }}" fill="none" stroke="#a7b874" stroke-width=".7" stroke-linecap="round" opacity=".8" />
        <path d="{{ $heart }}" fill="#7f9a52" />
        <circle r="2.6" fill="#6b4a2e" />
        <circle cx="2" cy="1.4" r="1.6" fill="#845a33" />
        <circle cx="-1.6" cy="1.8" r="1.5" fill="#7a5530" />
    </g>
</defs>

<g aria-hidden="true">
    {{-- sand, with grain, and grass along the inland edge --}}
    <rect width="820" height="460" fill="url(#bm-sand)" />
    <rect y="80" width="820" height="380" fill="url(#bm-grain)" />
    <path d="M0 436C70 428 128 444 196 437S318 428 402 438 548 428 626 437 744 429 820 438V460H0Z" fill="#a9b373" />
    <path d="M0 445C80 438 150 452 230 446S380 438 460 447 600 439 690 446 780 441 820 447V460H0Z" fill="#8f9c5a" />

    {{-- the sea: wet sand at the waterline, deep water to shallows, swell, surf --}}
    <path d="{{ $sea }}" transform="translate(0 11)" fill="#e2c995" />
    <path d="{{ $sea }}" fill="url(#bm-sea)" />
    <path d="{{ $sea }}" fill="url(#bm-swell)" />
    <path d="{{ $surf }}" transform="translate(0 -6)" fill="none" stroke="#bde8e0" stroke-width="9" opacity=".45" />
    <path d="{{ $surf }}" transform="translate(0 -6)" fill="none" stroke="#fff" stroke-width="1.2" stroke-linecap="round" stroke-dasharray="16 7 4 7" opacity=".75" />
    <path d="{{ $surf }}" fill="none" stroke="#fff" stroke-width="2.6" stroke-linecap="round" />
    <text x="410" y="38" text-anchor="middle" font-size="16" letter-spacing="2" class="fill-white/90 font-serif italic">The sea</text>

    {{-- a banca heading east --}}
    <g transform="translate(676 46) rotate(-6)">
        <path d="M-36 -2Q-52 -6 -72 -4M-36 2Q-52 6 -72 4" fill="none" stroke="#fff" stroke-width="1" stroke-linecap="round" opacity=".5" />
        <path d="M-28 3Q0 7 28 3" fill="none" stroke="#234f78" stroke-width="3" opacity=".25" />
        <path d="M-10 -11V11M10 -11V11" stroke="#845a33" stroke-width="1.1" />
        <path d="M-22 -11H22M-22 11H22" stroke="#ebdbbd" stroke-width="1.8" stroke-linecap="round" />
        <path d="M-30 0Q-14 -4.6 0 -4.6T30 0Q14 4.6 0 4.6T-30 0Z" fill="#faf7f1" />
        <path d="M-25 1.2Q0 3.6 25 1.2" fill="none" stroke="#2b74b4" stroke-width="1.1" />
        <path d="M-15 -.4Q0 -2.6 15 -.4Q0 1.6 -15 -.4Z" fill="#c9995a" />
    </g>

    {{-- palms: every shadow first (offset like the buildings'), so no palm sits under another's shade --}}
    @foreach ($palms as $i => [$x, $y, $scale, $turn, $lean])
        <g transform="translate({{ $x }} {{ $y }})" @if ($editor) x-show="palmClear({{ $i }})" @endif>
            <ellipse cx="3" cy="1.5" rx="5" ry="2" fill="#3a2c12" opacity=".18" />
            <use href="#bm-crown" transform="translate({{ $lean * $scale + 7 }} {{ -26 * $scale + 6 }}) rotate({{ $turn }}) scale({{ $scale }})" fill="#3a2c12" opacity=".15" />
        </g>
    @endforeach
    @foreach ($palms as $i => [$x, $y, $scale, $turn, $lean])
        @php $trunk = 'M0 0Q'.($lean * 0.3 * $scale).' '.(-14 * $scale).' '.($lean * $scale).' '.(-26 * $scale); @endphp
        <g transform="translate({{ $x }} {{ $y }})" @if ($editor) x-show="palmClear({{ $i }})" @endif>
            <ellipse rx="3" ry="1.4" fill="#6b4a2e" opacity=".45" />
            <path d="{{ $trunk }}" fill="none" stroke="#8a6a40" stroke-width="{{ 2.6 * $scale }}" stroke-linecap="round" />
            <path d="{{ $trunk }}" fill="none" stroke="#5b4326" stroke-width="{{ 2.6 * $scale }}" stroke-dasharray="1 2.2" opacity=".45" />
            <use href="#bm-palm" transform="translate({{ $lean * $scale }} {{ -26 * $scale }}) rotate({{ $turn }}) scale({{ $scale }})" />
        </g>
    @endforeach
</g>
