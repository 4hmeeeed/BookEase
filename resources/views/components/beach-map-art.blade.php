{{--
    One building on the beach map, drawn in its own box (0,0 to its width ×
    height from App\Models\MapPlace::KINDS), seen from the front and a little
    above with the sun at the upper left: the white cottages under nipa roofs,
    two-storey bahay kubo of bamboo and sawali, an iron-roofed function hall,
    a wooden deck for a landmark. The textures come from x-beach-map-ground,
    so it is drawn on the same page.

    part="shadow": its shadow on the sand. Used by the guests' map and the
    owner's editor.
--}}
@props(['kind', 'part' => 'all'])

@php
    // Nipa fringe: scallops hanging under an eave at $y, from $from to $to.
    $fringe = function (float $from, float $to, float $y, int $count): string {
        $step = ($to - $from) / $count;

        return "M{$from} {$y}".str_repeat('q'.round($step / 2, 2).' 2.8 '.round($step, 2).' 0', $count).'Z';
    };
    $shade = '#3a2c12';
@endphp

@switch($kind)
    @case('cottage')
        @if ($part === 'shadow')
            <path d="M7 7H65V33H62V43H10V33H7Z" fill="{{ $shade }}" opacity=".2" />
        @else
            {{-- a white cottage: open sides in shade, white-painted rail, posts and floor --}}
            <path d="M4 25H54V35H4Z" fill="#4a331b" opacity=".55" />
            <path d="M3 34H55V38H3Z" fill="#f6f2ea" />
            <path d="M3 37.6H55" stroke="#cdc3b2" stroke-width=".8" />
            <path d="M5 31H53" stroke="#fbf9f4" stroke-width="1.6" />
            <path d="M5 31H53" stroke="#cdc3b2" stroke-width=".5" transform="translate(0 1)" />
            <path d="M5 26.5V37.5M29 26.5V37.5M53 26.5V37.5" stroke="#fbf9f4" stroke-width="2.6" />
            <path d="M6.3 27V37.5M30.3 27V37.5M54.3 27V37.5" stroke="#cdc3b2" stroke-width=".6" />
            {{-- hip roof of nipa --}}
            <path d="M0 2H58L42 12H16Z" fill="#dfc796" />
            <path d="M0 2L16 12L0 28Z" fill="#ead6aa" />
            <path d="M58 2V28L42 12Z" fill="#a9793f" />
            <path d="M16 12H42L58 28H0Z" fill="#cc9e5e" />
            <path d="M0 2H58V28H0Z" fill="url(#bm-thatch)" />
            <path d="M0 2L16 12M58 2L42 12M0 28L16 12M58 28L42 12" stroke="#845a33" stroke-width=".6" opacity=".55" />
            <path d="M16 12H42" stroke="#6b4a2e" stroke-width="2" stroke-linecap="round" />
            {{-- white fascia board along the front eave --}}
            <path d="M-1 26.5H59V30.5H-1Z" fill="#fbf9f4" />
            <path d="M-1 30.5H59" stroke="#cdc3b2" stroke-width=".7" />
        @endif
        @break

    @case('kubo')
        @if ($part === 'shadow')
            <path d="M44 5L82 41H74V106H14V41H6Z" fill="{{ $shade }}" opacity=".2" />
        @endif
        @if ($part !== 'shadow')
            {{-- one house, two storeys. Upper storey: woven sawali walls, two windows under propped-open shutters --}}
            <path d="M5 33H65V60H5Z" fill="#ecd8ad" />
            <path d="M5 33H65V60H5Z" fill="url(#bm-sawali)" />
            <path d="M50 33H65V60H50Z" fill="#4a331b" opacity=".12" />
            <path d="M12 43H25V53H12ZM45 43H58V53H45Z" fill="#4a331b" />
            <path d="M18.5 43V53M51.5 43V53" stroke="#cfa66c" stroke-width="1.2" />
            <path d="M10 42.5H27L25 38H12ZM43 42.5H60L58 38H45Z" fill="#b4844a" />
            <path d="M3 59.5H67V63.5H3Z" fill="#845a33" />
            {{-- tall pyramid roof of nipa --}}
            <path d="M35 0L-3 35H35Z" fill="#e3ca97" />
            <path d="M35 0L73 35H35Z" fill="#b4844a" />
            <path d="M35 0L73 35H-3Z" fill="url(#bm-thatch)" />
            <path d="{{ $fringe(-3, 73, 35, 24) }}" fill="#a9793f" />
            <path d="M35 0V35" stroke="#845a33" stroke-width=".7" opacity=".5" />
            {{-- ground floor: bamboo slats between corner posts, a door, two small windows, a step --}}
            <path d="M7 63.5H63V100H7Z" fill="#dec496" />
            <path d="M7 63.5H63V100H7Z" fill="url(#bm-slats)" />
            <path d="M48 63.5H63V100H48Z" fill="#4a331b" opacity=".12" />
            <path d="M12.5 72H21.5V80H12.5ZM48.5 72H57.5V80H48.5Z" fill="#4a331b" />
            <path d="M17 72V80M53 72V80" stroke="#cfa66c" stroke-width="1" />
            <rect x="27" y="74" width="16" height="26" fill="#4a331b" />
            <path d="M25.5 73.5H44.5" stroke="#845a33" stroke-width="1.8" />
            <path d="M7 63.5V100M63 63.5V100" stroke="#6b4a2e" stroke-width="3" />
            <path d="M23 99.5H47" stroke="#a4723c" stroke-width="2" />
        @endif
        @break

    @case('hall')
        @if ($part === 'shadow')
            <path d="M9 8H259V68H255V98H13V68H9Z" fill="{{ $shade }}" opacity=".2" />
        @else
            {{-- open hall: shade between the posts, the floor slab, front steps --}}
            <path d="M5 56H245V86H5Z" fill="#4a331b" opacity=".55" />
            <path d="M3 85.5H247V92H3Z" fill="#d6b27a" />
            <path d="M3 85.5H247" stroke="#845a33" stroke-width=".8" />
            <path d="{{ collect(range(6, 244, 34))->map(fn ($x) => "M{$x} 60V88")->join('') }}" stroke="#6b4a2e" stroke-width="3" />
            <path d="M108 91.5H142" stroke="#a4723c" stroke-width="2.5" />
            {{-- hip roof of painted iron sheets --}}
            <path d="M0 2H250L212 30H38Z" fill="#2b8781" />
            <path d="M0 2L38 30L0 62Z" fill="#45a39d" />
            <path d="M250 2V62L212 30Z" fill="#1c4747" />
            <path d="M38 30H212L250 62H0Z" fill="#216c69" />
            <path d="M0 2H250V62H0Z" fill="url(#bm-iron)" />
            <path d="M0 2L38 30M250 2L212 30M0 62L38 30M250 62L212 30" stroke="#163a3b" stroke-width=".8" opacity=".6" />
            <path d="M38 30H212" stroke="#163a3b" stroke-width="2.2" stroke-linecap="round" />
            <path d="M0 62H250" stroke="#163a3b" stroke-width="1.6" />
        @endif
        @break

    @default
        {{-- a landmark: a round wooden deck with a pennant --}}
        @if ($part === 'shadow')
            <ellipse cx="43" cy="35" rx="35" ry="17" fill="{{ $shade }}" opacity=".2" />
        @else
            <ellipse cx="36" cy="32" rx="35" ry="18" fill="#845a33" />
            <ellipse cx="36" cy="28" rx="35" ry="18" fill="#d9b67f" />
            <ellipse cx="36" cy="28" rx="35" ry="18" fill="url(#bm-planks)" />
            <ellipse cx="36" cy="28" rx="27" ry="13" fill="none" stroke="#a4723c" stroke-width=".8" opacity=".7" />
            <path d="M36 28V3" stroke="#6b4a2e" stroke-width="1.6" stroke-linecap="round" />
            <path d="M37 3.5 51 8 37 12.5Z" class="fill-coral-500" />
        @endif
@endswitch
