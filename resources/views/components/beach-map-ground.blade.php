{{-- The beach under the map, on an 820 × 460 board: sand with a faint chart grid, the sea along the top. --}}
@props(['id' => 'beach-map-grid'])
<defs>
    <pattern id="{{ $id }}" width="40" height="40" patternUnits="userSpaceOnUse">
        <path d="M40 0H0V40" fill="none" class="stroke-sand-200" stroke-width="0.6" />
    </pattern>
</defs>
<rect width="820" height="460" class="fill-cream-deep" />
<rect width="820" height="460" fill="url(#{{ $id }})" />

<g aria-hidden="true">
    <path d="M0 0H820V84C742 98 688 76 600 88S430 100 340 86 150 98 0 88Z" class="fill-ocean-300" />
    <path d="M0 0H820V58C720 70 650 50 560 62S380 72 300 58 120 70 0 60Z" class="fill-ocean-400/60" />
    <path d="M0 26C140 36 260 22 400 32S660 40 820 28" fill="none" class="stroke-ocean-100" stroke-width="1" stroke-dasharray="2 6" />
    <path d="M0 88C150 98 250 86 340 86S520 100 600 88 742 98 820 84" fill="none" class="stroke-white" stroke-width="2.5" stroke-linecap="round" />
    <text x="410" y="40" text-anchor="middle" class="fill-white font-serif italic" font-size="17" letter-spacing="6">THE SEA</text>
</g>
