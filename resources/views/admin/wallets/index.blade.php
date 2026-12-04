{{-- Owner's e-wallets: where guests send GCash or Maya. Maya stays hidden from guests until it is set up here. --}}
@php
    $gcash = $live['gcash'] ?? null;
    $mayaLive = $live['maya'] ?? null;
@endphp

<x-app-layout>
    <x-slot name="header">
        <x-page-header eyebrow="Owner console" title="E-wallets">
            The wallets guests can send their down payment or balance to. A wallet appears on guests' booking pages only while it is set up, and staff still check every receipt before it counts.
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
        @if ($gatewayOn)
            <p class="mb-6 rounded-lg border border-sand-200 bg-sand-50 px-4 py-3 text-sm text-gray-700">
                Online checkout is switched on, so guests pay through the payment provider instead of sending to these wallets.
            </p>
        @endif

        <div class="grid gap-6 md:grid-cols-2" x-reveal.stagger>
            {{-- GCash: set on the server (.env) --}}
            <section class="card flex flex-col p-6" aria-labelledby="gcash-heading">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="grid h-10 w-10 place-items-center rounded-full bg-ocean-600 text-sm font-bold text-white" aria-hidden="true">G</span>
                        <h2 id="gcash-heading" class="font-serif text-2xl font-semibold text-lagoon-950">GCash</h2>
                    </div>
                    @if ($gcash)
                        <span class="badge badge-confirmed"><span class="badge-dot is-live"></span>Guests see it</span>
                    @else
                        <span class="badge badge-checked-out"><span class="badge-dot"></span>Not set up</span>
                    @endif
                </div>

                @if ($gcash)
                    @include('admin.wallets._details', ['wallet' => $gcash])
                @else
                    <p class="mt-4 text-sm text-gray-600">Guests don't see GCash on their booking page.</p>
                @endif

                <p class="mt-auto pt-6 text-xs text-gray-500">Set up on the server by the website's developer.</p>
            </section>

            {{-- Maya: the owner sets it up here --}}
            <section class="card flex flex-col p-6" aria-labelledby="maya-heading">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="grid h-10 w-10 place-items-center rounded-full bg-lagoon-600 text-sm font-bold text-white" aria-hidden="true">M</span>
                        <h2 id="maya-heading" class="font-serif text-2xl font-semibold text-lagoon-950">Maya</h2>
                    </div>
                    @if ($mayaLive)
                        <span class="badge badge-confirmed"><span class="badge-dot is-live"></span>Guests see it</span>
                    @else
                        <span class="badge badge-checked-out"><span class="badge-dot"></span>Not set up</span>
                    @endif
                </div>

                @if ($mayaLive)
                    @include('admin.wallets._details', ['wallet' => $mayaLive])
                    @if ($maya)
                        <p class="mt-4 text-xs text-gray-500">Last changed {{ $maya->updated_at->format('M j, Y g:i A') }}{{ $maya->updatedBy ? ' by '.$maya->updatedBy->name : '' }}.</p>
                    @else
                        <p class="mt-4 text-xs text-gray-500">Set up on the server. Saving it here lets you change or turn it off yourself.</p>
                    @endif
                @else
                    <p class="mt-4 text-sm leading-relaxed text-gray-600">
                        Guests don't see Maya anywhere: not on their booking page, not on the home page, and the chatbot doesn't offer it.
                        Set it up once the resort has a Maya account for payments.
                    </p>
                @endif

                <div class="mt-auto pt-6">
                    <a href="{{ route('admin.wallets.edit') }}" class="{{ $mayaLive ? 'btn-ghost' : 'btn-primary' }}">
                        {{ $mayaLive ? 'Change Maya details' : 'Set up Maya' }}
                    </a>
                </div>
            </section>
        </div>

        <p class="mt-8 max-w-prose text-sm text-gray-600">
            BookEase keeps only the number, the account name and the QR picture guests send to. It never asks for a wallet PIN, password or one-time code, and neither should anyone else.
        </p>
    </div>
</x-app-layout>
