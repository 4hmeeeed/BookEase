{{-- Set up or change the resort's Maya wallet. Guests see these exact details on their booking page. --}}
@php
    $currentQr = $maya?->qr_url;
@endphp

<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('admin.wallets.index') }}" class="link-underline text-sm">&larr; E-wallets</a>
        <div class="mt-3"><x-page-header eyebrow="E-wallets" :title="$isOn ? 'Change Maya details' : 'Set up Maya'" /></div>
    </x-slot>

    <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8"
         x-data="{ number: @js(old('number', $number)), name: @js(old('account_name', $accountName)),
                   qr: @js($currentQr), removed: false,
                   pick(e) { const f = e.target.files[0]; if (f) { this.qr = URL.createObjectURL(f); this.removed = false } } }">

        <form method="POST" action="{{ route('admin.wallets.update') }}" enctype="multipart/form-data" class="grid gap-8 lg:grid-cols-[1fr_20rem]">
            @csrf
            @method('PUT')

            <div class="card space-y-6 p-6 sm:p-8">
                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <x-input-label for="number" value="Maya number" />
                        <x-text-input id="number" name="number" class="mt-1.5 font-mono tracking-wider" x-model="number" required
                                      inputmode="tel" autocomplete="off" maxlength="20" placeholder="0918 765 4321" autofocus />
                        <x-input-error :messages="$errors->get('number')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="number_confirmation" value="Type the number again" />
                        <x-text-input id="number_confirmation" name="number_confirmation" class="mt-1.5 font-mono tracking-wider" required
                                      inputmode="tel" autocomplete="off" maxlength="20" placeholder="0918 765 4321" />
                    </div>
                </div>
                <p class="-mt-3 text-xs text-gray-500">The mobile number of the Maya account guests send to. Typed twice so a typo can't send money to someone else.</p>

                <div>
                    <x-input-label for="account_name" value="Account name" />
                    <x-text-input id="account_name" name="account_name" class="mt-1.5" x-model="name" required maxlength="{{ \App\Models\PaymentWallet::NAME_MAX }}" placeholder="e.g. Labnasan Resort" />
                    <p class="mt-1.5 text-xs text-gray-500">The name guests see in Maya before they send, so they know it's the resort.</p>
                    <x-input-error :messages="$errors->get('account_name')" class="mt-2" />
                </div>

                <div class="space-y-3">
                    <span class="block text-sm font-semibold text-lagoon-900">QR code <span class="font-normal text-gray-500">(optional)</span></span>
                    <label class="group flex cursor-pointer items-center gap-4 rounded-lg border-2 border-dashed border-lagoon-950/15 bg-white p-4 transition-colors duration-200 hover:border-lagoon-700/40 focus-within:ring-2 focus-within:ring-lagoon-400">
                        <span class="grid h-20 w-20 shrink-0 place-items-center overflow-hidden rounded-md border border-sand-200 bg-sand-50">
                            <template x-if="qr && ! removed"><img :src="qr" alt="QR code preview" class="h-full w-full object-contain p-1"></template>
                            <svg x-show="! qr || removed" class="h-8 w-8 text-lagoon-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 18h2v2h-2zM14 18h2M18 14h2" /></svg>
                        </span>
                        <span class="text-sm text-gray-600">
                            <span class="block font-semibold text-lagoon-800">Choose the QR picture</span>
                            In Maya, open your QR code and save it as a picture. JPG, PNG or WebP, up to 4 MB.
                        </span>
                        <input type="file" name="qr" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pick">
                    </label>
                    <x-input-error :messages="$errors->get('qr')" class="mt-2" />

                    @if ($currentQr)
                        <label class="flex items-center gap-2 text-sm text-gray-600">
                            <input type="checkbox" name="remove_qr" value="1" x-model="removed" class="rounded border-sand-300 text-coral-600 focus:ring-coral-500">
                            Remove the current QR code
                        </label>
                    @endif
                </div>

                <p class="rounded-lg border border-sand-200 bg-sand-50 px-4 py-3 text-sm text-gray-700">
                    Only the number, name and QR picture are kept. Never type your Maya PIN, password or one-time code here or anywhere on this website.
                </p>
            </div>

            {{-- What guests will see --}}
            <aside class="space-y-4">
                <div class="card overflow-hidden lg:sticky lg:top-24">
                    <div class="bg-gradient-to-r from-lagoon-800 to-lagoon-700 px-5 py-3 text-cream">
                        <p class="text-xs font-semibold uppercase tracking-wider text-lagoon-100">What guests will see</p>
                    </div>
                    <div class="space-y-3 p-5 text-sm">
                        <template x-if="qr && ! removed"><img :src="qr" alt="" class="h-32 w-32 rounded-md border border-sand-200 bg-white object-contain p-1"></template>
                        <div><p class="text-gray-500">Maya number</p><p class="font-mono text-lg font-semibold tracking-wider text-lagoon-950" x-text="number || '—'">{{ $number ?: '—' }}</p></div>
                        <div><p class="text-gray-500">Account name</p><p class="font-semibold text-gray-800" x-text="name || '—'">{{ $accountName ?: '—' }}</p></div>
                    </div>
                </div>
            </aside>

            <div class="flex flex-wrap justify-end gap-3 lg:col-span-2">
                <a href="{{ route('admin.wallets.index') }}" class="btn-ghost">Cancel</a>
                <x-primary-button>{{ $isOn ? 'Save changes' : 'Save and show Maya to guests' }}</x-primary-button>
            </div>
        </form>

        @if ($isOn)
            <section class="mt-10 flex flex-col gap-4 rounded-2xl border border-coral-200 bg-coral-50/50 p-6 sm:flex-row sm:items-center sm:justify-between" aria-labelledby="turn-off-heading">
                <div>
                    <h2 id="turn-off-heading" class="font-serif text-xl font-semibold text-lagoon-950">Stop taking Maya</h2>
                    <p class="mt-1 text-sm text-gray-600">Guests stop seeing Maya right away. Receipts already sent can still be verified.</p>
                </div>
                <button type="button" class="btn-ghost shrink-0 text-coral-700" @click="$dispatch('open-modal', 'turn-off-maya')">Turn off Maya</button>
            </section>

            <x-modal name="turn-off-maya" maxWidth="md" focusable>
                <form method="POST" action="{{ route('admin.wallets.destroy') }}" class="p-6">
                    @csrf @method('DELETE')
                    <h2 class="font-serif text-2xl font-semibold text-lagoon-950">Turn off Maya?</h2>
                    <p class="mt-2 text-sm text-gray-600">The Maya number, name and QR code are removed from the website. Guests can still pay at the front desk, and you can set Maya up again any time.</p>
                    <div class="mt-6 flex justify-end gap-3">
                        <x-secondary-button x-on:click="$dispatch('close')">Keep Maya</x-secondary-button>
                        <x-danger-button>Turn off Maya</x-danger-button>
                    </div>
                </form>
            </x-modal>
        @endif
    </div>
</x-app-layout>
