<x-app-layout>
    <x-slot name="header">
        <x-page-header eyebrow="Owner console" title="Beach map">
            Lay out the resort as guests will see it. Drag buildings into place, add or remove them, and pin a unit to each one. Each floor of a bahay kubo can hold its own unit.
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8"
         x-data="mapEditor({
             places: @js($places),
             units: @js($units),
             kinds: @js($kinds),
             board: @js($board),
         })"
         @pointermove.window="pointerMove($event)" @pointerup.window="pointerUp()" @pointercancel.window="pointerUp()">

        @if ($errors->any())
            <div class="mb-6 rounded-lg border border-coral-200 bg-coral-50 p-4 text-sm text-coral-900" role="alert">
                <p class="font-semibold">The map wasn’t saved.</p>
                <ul class="mt-1 list-inside list-disc">
                    @foreach (collect($errors->all())->unique() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
            {{-- The board --}}
            <div class="min-w-0">
                <div class="overflow-x-auto rounded-2xl border border-lagoon-950/10 bg-cream-deep shadow-sm">
                    <div x-ref="board" class="relative aspect-[820/460] min-w-[620px] select-none" @pointerdown.self="select(null)">
                        <svg viewBox="0 0 820 460" class="pointer-events-none absolute inset-0 h-full w-full" aria-hidden="true">
                            <x-beach-map-ground id="editor-grid" />
                        </svg>

                        <template x-for="place in places" :key="place.key">
                            <button type="button" :id="'place-' + place.key"
                                    class="group absolute touch-none rounded-sm outline-none transition-[box-shadow,filter] duration-150 focus-visible:ring-2 focus-visible:ring-coral-500 focus-visible:ring-offset-2"
                                    :class="[
                                        dragging?.place === place ? 'cursor-grabbing drop-shadow-lg' : 'cursor-grab hover:drop-shadow-md',
                                        selectedKey === place.key ? 'ring-2 ring-coral-500 ring-offset-2 ring-offset-cream-deep' : '',
                                    ]"
                                    :style="boxStyle(place)"
                                    :aria-label="title(place) + (summary(place) ? ', ' + summary(place) : '') + '. Drag or use the arrow keys to move it.'"
                                    :aria-pressed="selectedKey === place.key"
                                    @pointerdown="pointerDown($event, place)"
                                    @keydown="nudge($event, place)"
                                    @click="select(place)">
                                {{-- cottage: hip roof from above --}}
                                <svg x-show="place.kind === 'cottage'" viewBox="0 0 58 38" preserveAspectRatio="none" class="h-full w-full overflow-visible" aria-hidden="true">
                                    <rect x="0.8" y="0.8" width="56.4" height="36.4" rx="3" stroke-width="1.6" :class="place.units[1] ? 'fill-lagoon-200 stroke-lagoon-800' : 'fill-white/40 stroke-sand-500'" :stroke-dasharray="place.units[1] ? null : '4 3'" />
                                    <path d="M1 1 57 37M57 1 1 37" class="stroke-lagoon-800" stroke-width="0.7" opacity=".45" />
                                </svg>
                                {{-- two-storey bahay kubo: upper floor (roof + top storey), ground floor --}}
                                <svg x-show="place.kind === 'kubo'" viewBox="0 0 70 100" preserveAspectRatio="none" class="h-full w-full overflow-visible" aria-hidden="true">
                                    <path d="M0.8 32 35 0.8 69.2 32V62H0.8Z" stroke-width="1.6" stroke-linejoin="round" :class="place.units[2] ? 'fill-lagoon-200 stroke-lagoon-800' : 'fill-white/40 stroke-sand-500'" :stroke-dasharray="place.units[2] ? null : '4 3'" />
                                    <path d="M0.8 62H69.2V99.2H0.8Z" stroke-width="1.6" :class="place.units[1] ? 'fill-lagoon-300 stroke-lagoon-800' : 'fill-white/40 stroke-sand-500'" :stroke-dasharray="place.units[1] ? null : '4 3'" />
                                    <rect x="27" y="76" width="16" height="24" class="fill-none stroke-lagoon-800" stroke-width="1" opacity=".6" />
                                    <text x="35" y="50" text-anchor="middle" font-size="10" class="fill-lagoon-900 font-sans font-semibold">2F</text>
                                    <text x="12" y="85" text-anchor="middle" font-size="10" class="fill-lagoon-900 font-sans font-semibold">1F</text>
                                </svg>
                                {{-- function hall --}}
                                <svg x-show="place.kind === 'hall'" viewBox="0 0 250 92" preserveAspectRatio="none" class="h-full w-full overflow-visible" aria-hidden="true">
                                    <rect x="0.9" y="0.9" width="248.2" height="90.2" rx="4" stroke-width="1.8" :class="place.units[1] ? 'fill-lagoon-200 stroke-lagoon-800' : 'fill-white/40 stroke-sand-500'" :stroke-dasharray="place.units[1] ? null : '5 4'" />
                                    <rect x="6" y="6" width="238" height="80" rx="2" class="fill-none stroke-lagoon-800" stroke-width="0.6" opacity=".4" />
                                </svg>
                                {{-- landmark --}}
                                <svg x-show="place.kind === 'landmark'" viewBox="0 0 72 52" preserveAspectRatio="none" class="h-full w-full overflow-visible" aria-hidden="true">
                                    <ellipse cx="36" cy="26" rx="35" ry="25" class="fill-sand-100 stroke-gray-500" stroke-width="1.5" />
                                    <circle cx="36" cy="22" r="5" class="fill-gray-500" />
                                </svg>

                                {{-- Name and pinned units: right of a cottage, under the rest, inside the hall --}}
                                <span class="pointer-events-none absolute whitespace-nowrap text-left leading-tight"
                                      :class="{
                                          'left-full top-0 ml-1.5': place.kind === 'cottage',
                                          'left-1/2 top-full mt-1 -translate-x-1/2 text-center': place.kind === 'kubo' || place.kind === 'landmark',
                                          'inset-0 grid place-content-center text-center': place.kind === 'hall',
                                      }">
                                    {{-- The unit(s) first; the place's name below, small. Full text is in the side panel. --}}
                                    <span class="block max-w-[10rem] truncate whitespace-nowrap font-serif text-[11px] font-semibold"
                                          :class="place.kind === 'landmark' ? 'italic font-normal text-gray-600' : (summary(place) && summary(place) !== 'No unit yet' ? 'text-lagoon-950' : 'italic font-normal text-sand-700')"
                                          x-text="place.kind === 'landmark' || !summary(place) || summary(place) === 'No unit yet' ? title(place) : summary(place)"></span>
                                    <span x-show="place.kind !== 'landmark' && summary(place) && summary(place) !== 'No unit yet'"
                                          class="block max-w-[10rem] truncate whitespace-nowrap text-[9.5px] font-semibold uppercase tracking-wide text-lagoon-700" x-text="title(place)"></span>
                                </span>
                            </button>
                        </template>
                    </div>
                </div>
                <p class="mt-2 text-xs text-gray-500">Drag a place to move it, or select it and use the arrow keys (hold Shift for bigger steps). The sea stays along the top.</p>
            </div>

            {{-- Side panel --}}
            <aside class="space-y-4">
                <form method="POST" action="{{ route('admin.beach-map.update') }}" @submit="submit()" class="card flex items-center justify-between gap-3 p-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="layout" :value="layoutJson">
                    <p class="text-sm" role="status" aria-live="polite">
                        <span x-show="dirty" x-cloak class="font-semibold text-coral-700">Unsaved changes</span>
                        <span x-show="!dirty" class="text-gray-600">All changes saved</span>
                    </p>
                    <button type="submit" class="btn-primary" :disabled="!dirty">Save the map</button>
                </form>

                <section class="card p-4" aria-labelledby="add-heading">
                    <h2 id="add-heading" class="eyebrow">Add to the map</h2>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        @foreach ($kinds as $kind => $info)
                            <button type="button" class="btn-light justify-center text-sm" @click="add(@js($kind))" :disabled="places.length >= board.maxPlaces">
                                {{ $kind === 'kubo' ? 'Bahay kubo (2F)' : $info['name'] }}
                            </button>
                        @endforeach
                    </div>
                </section>

                {{-- The selected place --}}
                <section class="card p-4" aria-live="polite">
                    <template x-if="selected">
                        <div class="space-y-4">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <p class="eyebrow" x-text="kinds[selected.kind].name"></p>
                                    <h2 class="mt-0.5 font-serif text-lg font-semibold text-lagoon-950" x-text="title(selected)"></h2>
                                </div>
                                <button type="button" class="text-sm text-gray-500 hover:text-lagoon-900" @click="select(null)" aria-label="Close">&times;</button>
                            </div>

                            <div>
                                <label for="place-label" class="text-sm font-semibold text-gray-800" x-text="selected.kind === 'landmark' ? 'Name' : 'Name (optional)'"></label>
                                <input id="place-label" type="text" class="field mt-1.5" :maxlength="board.labelMax"
                                       x-model="selected.label" @input="dirty = true"
                                       :placeholder="selected.kind === 'landmark' ? 'e.g. Karaoke stage, Parking' : 'e.g. Cottage row, 1st from the sea'">
                                <p class="mt-1.5 text-xs text-gray-500" x-show="selected.kind !== 'landmark'">Guests and the chatbot use this to say where the unit is. Left blank, it’s described by where it stands.</p>
                            </div>

                            <template x-for="floor in floors(selected).slice().reverse()" :key="selected.key + '-' + floor">
                                <div>
                                    <label :for="'unit-' + floor" class="text-sm font-semibold text-gray-800"
                                           x-text="floors(selected).length > 1 ? (floor === 2 ? 'Upper floor unit' : 'Ground floor unit') : 'Unit here'"></label>
                                    <select :id="'unit-' + floor" class="field mt-1.5" @change="assign(selected, floor, $event.target.value)">
                                        <option value="" :selected="!selected.units[floor]">No unit</option>
                                        <template x-for="unit in units" :key="unit.id">
                                            <option :value="unit.id" :selected="Number(selected.units[floor]) === unit.id"
                                                    x-text="unit.name + ' (' + unit.type + ')' + (unit.listed ? '' : ', not listed') + (pinnedAt(unit.id, { key: selected.key, floor }) ? ', now on ' + pinnedAt(unit.id, { key: selected.key, floor }) : '')"></option>
                                        </template>
                                    </select>
                                </div>
                            </template>
                            <p x-show="!floors(selected).length" class="text-sm text-gray-600">Landmarks help guests find their way. They can’t be booked.</p>

                            <button type="button" class="btn-danger w-full justify-center" @click="remove(selected)">Remove from the map</button>
                            <p class="text-xs text-gray-500">Removing a building takes its units off the map. The units themselves stay listed.</p>
                        </div>
                    </template>
                    <p x-show="!selected" class="text-sm text-gray-600">Select a place on the map to name it or pin a unit to it.</p>
                </section>

                {{-- Every place, for keyboard and screen-reader users and a quick overview --}}
                <section class="card p-4" aria-labelledby="places-heading">
                    <h2 id="places-heading" class="eyebrow">On the map (<span x-text="places.length"></span>)</h2>
                    <ul class="mt-2 max-h-72 divide-y divide-sand-200 overflow-y-auto">
                        <template x-for="place in places" :key="'list-' + place.key">
                            <li>
                                <button type="button" class="flex w-full items-baseline justify-between gap-3 rounded-md px-2 py-2 text-left text-sm transition-colors duration-150 hover:bg-sand-50"
                                        :class="selectedKey === place.key && 'bg-sand-100'" @click="select(place)">
                                    <span class="truncate font-semibold text-lagoon-950" x-text="title(place)"></span>
                                    <span class="shrink-0 truncate text-xs text-gray-500" x-text="summary(place) || kinds[place.kind].name"></span>
                                </button>
                            </li>
                        </template>
                    </ul>
                </section>
            </aside>
        </div>

        {{-- Without scripts: what's on the map now. --}}
        <noscript>
            <ul class="mt-6 text-sm">
                @foreach ($places as $place)
                    <li>{{ $place['label'] ?? $kinds[$place['kind']]['name'] }}</li>
                @endforeach
            </ul>
        </noscript>
    </div>
</x-app-layout>
