<x-public-layout :title="$cottage->name">
    <section class="mx-auto max-w-7xl px-4 pb-16 pt-8 sm:px-6 lg:px-8">
        <a href="{{ route('cottages.index') }}" class="link-underline text-sm">&larr; All cottages</a>

        <div class="mt-6 grid gap-10 lg:grid-cols-[1.25fr_1fr]">
            <div class="lg:sticky lg:top-24 lg:self-start">
                <div x-tilt="3" class="tilt group overflow-hidden rounded-lg shadow-plate">
                    <x-cottage-image :cottage="$cottage" morph class="aspect-[4/3]" />
                </div>
                @if ($cottage->has_sample_photo && $cottage->photo_credit)
                    <p class="mt-2 text-xs text-gray-500">Sample photo, not Labnasan Resort. {{ $cottage->photo_credit }}</p>
                @endif
            </div>

            <div class="animate-fade-up [animation-delay:160ms]">
                <span class="badge badge-confirmed"><span class="badge-dot"></span>{{ $cottage->type->label() }}</span>
                <h1 class="mt-4 font-display text-4xl leading-[1.05] text-lagoon-950 sm:text-5xl">{{ $cottage->name }}</h1>

                @php $nightly = $cottage->bookedByTheNight(); @endphp
                <dl class="mt-7 grid grid-cols-2 divide-x divide-lagoon-950/10 border-y border-lagoon-950/10">
                    <div class="py-4 pr-4">
                        <dt class="sounding text-gray-500">{{ $nightly ? 'Nightly rate' : 'Hourly rate' }}</dt>
                        <dd class="tabular mt-1 text-3xl font-semibold tracking-tight text-lagoon-950">{{ $cottage->formatted_price }}@unless ($nightly) <span class="text-base font-medium text-gray-500">per hour</span>@endunless</dd>
                    </div>
                    @if ($nightly)
                        <div class="py-4 pl-5">
                            <dt class="sounding text-gray-500">Sleeps up to</dt>
                            <dd class="tabular mt-1 text-3xl font-semibold tracking-tight text-lagoon-950">{{ $cottage->capacity }} <span class="text-base font-medium text-gray-500">{{ Str::plural('guest', $cottage->capacity) }}</span></dd>
                        </div>
                    @else
                        <div class="py-4 pl-5">
                            <dt class="sounding text-gray-500">Holds up to</dt>
                            <dd class="tabular mt-1 text-3xl font-semibold tracking-tight text-lagoon-950">{{ $cottage->capacity }} <span class="text-base font-medium text-gray-500">{{ Str::plural('guest', $cottage->capacity) }}</span></dd>
                        </div>
                    @endif
                </dl>

                @if ($cottage->description)
                    <div class="mt-6 max-w-prose whitespace-pre-line leading-relaxed text-gray-700">{{ $cottage->description }}</div>
                @endif

                @if (filled($cottage->amenities))
                    <section class="mt-8" aria-labelledby="amenities-heading">
                        <h2 id="amenities-heading" class="font-serif text-xl text-lagoon-950">Amenities</h2>
                        <ul class="mt-3 grid gap-x-6 gap-y-2 text-gray-700 sm:grid-cols-2">
                            @foreach ($cottage->amenities as $amenity)
                                <li class="flex items-start gap-2.5">
                                    <svg class="mt-1 h-4 w-4 shrink-0 text-lagoon-600" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8.5 6.5 12 13 4.5" /></svg>
                                    {{ $amenity }}
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if ($nightly)
                    @include('cottages._calendar')
                @else
                    @php $contact = array_filter((array) config('bookease.contact', [])); @endphp
                    {{-- the hall is rented by the hour; BookEase books whole nights, so guests reserve it with the resort --}}
                    <section class="card mt-8 p-5 sm:p-6" aria-labelledby="reserve-heading">
                        <h2 id="reserve-heading" class="font-serif text-xl font-semibold text-lagoon-950">Reserve it by contacting the resort</h2>
                        <p class="mt-2 leading-relaxed text-gray-700">
                            The {{ $cottage->name }} is rented by the hour at {{ $cottage->rate_label }}, so it isn’t booked on this website.
                            Tell the resort the date, the hours you need and how many people are coming.
                        </p>
                        @if ($contact)
                            <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                                @isset($contact['phone'])
                                    <dt class="text-gray-500">Phone</dt>
                                    <dd><a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact['phone']) }}" class="link-underline font-semibold text-lagoon-900">{{ $contact['phone'] }}</a></dd>
                                @endisset
                                @isset($contact['email'])
                                    <dt class="text-gray-500">Email</dt>
                                    <dd><a href="mailto:{{ $contact['email'] }}" class="link-underline font-semibold text-lagoon-900">{{ $contact['email'] }}</a></dd>
                                @endisset
                                @if (isset($contact['facebook']) && Str::startsWith($contact['facebook'], ['https://', 'http://']))
                                    <dt class="text-gray-500">Facebook</dt>
                                    <dd><a href="{{ $contact['facebook'] }}" class="link-underline font-semibold text-lagoon-900" rel="noopener" target="_blank">Message the resort</a></dd>
                                @endif
                            </dl>
                        @else
                            <p class="mt-3 text-sm text-gray-600">Ask at the front desk when you’re at the resort.</p>
                        @endif
                    </section>
                @endif
            </div>
        </div>
    </section>

    @if ($others->isNotEmpty())
        <section class="border-t border-lagoon-950/10 bg-cream-deep/70">
            <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
                <h2 x-reveal class="font-display text-4xl text-lagoon-950">You might also like</h2>
                <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3" x-reveal.stagger.rise>
                    @foreach ($others as $other)
                        <x-cottage-card :cottage="$other" />
                    @endforeach
                </div>
            </div>
        </section>
    @endif
</x-public-layout>
