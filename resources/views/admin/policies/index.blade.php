<x-app-layout>
    <x-slot name="header">
        <x-page-header eyebrow="Owner console" title="House rules">
            Fees and rules the chatbot may quote to guests, such as extra persons, pets or outside food. If a rule isn't here, the chatbot tells guests to ask the resort.
            <x-slot name="actions">
                <a href="{{ route('admin.policies.create') }}" class="btn-coral">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                    Add a rule
                </a>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8"
         x-data="{ target: { name: '', url: '' } }">

        @if ($policies->isEmpty())
            <div class="card animate-pop-in p-12 text-center">
                <p class="font-serif text-2xl font-semibold text-lagoon-950">No house rules yet</p>
                <p class="mt-2 text-gray-600">Add the extra-person fee, pet rule or outside-food rule so the chatbot can answer guests.</p>
                <a href="{{ route('admin.policies.create') }}" class="btn-primary mt-6">Add a rule</a>
            </div>
        @else
            <ol class="space-y-3" x-reveal.stagger>
                @foreach ($policies as $policy)
                    <li @class(['card group flex flex-col gap-4 p-4 transition-[transform,box-shadow,border-color] duration-300 ease-out-soft hover:-translate-y-0.5 hover:shadow-lift sm:flex-row sm:items-start sm:p-5',
                                'opacity-70 hover:opacity-100' => ! $policy->is_active])>
                        <span class="sounding w-8 shrink-0 pt-1 tabular-nums text-gray-500">{{ $policy->sort_order }}</span>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="font-serif text-lg font-semibold text-lagoon-950">{{ $policy->title }}</h3>
                                @if ($policy->is_active)
                                    <span class="badge badge-confirmed"><span class="badge-dot is-live"></span>Chatbot quotes it</span>
                                @else
                                    <span class="badge badge-checked-out"><span class="badge-dot"></span>Hidden</span>
                                @endif
                            </div>
                            <p class="mt-1.5 max-w-prose whitespace-pre-line text-sm leading-relaxed text-gray-700">{{ $policy->body }}</p>
                        </div>

                        <div class="flex items-center gap-1 self-end sm:self-start">
                            <a href="{{ route('admin.policies.edit', $policy) }}" class="rounded-md px-3 py-2 text-sm font-semibold text-gray-700 transition hover:bg-sand-100 active:scale-95">Edit</a>
                            <button type="button"
                                    @click="target = { name: @js($policy->title), url: @js(route('admin.policies.destroy', $policy)) }; $dispatch('open-modal', 'confirm-delete')"
                                    class="rounded-md p-2 text-coral-600 transition hover:bg-coral-50 active:scale-90" aria-label="Delete {{ $policy->title }}">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3" /></svg>
                            </button>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif

        <x-modal name="confirm-delete" maxWidth="md" focusable>
            <form method="POST" :action="target.url" class="p-6">
                @csrf @method('DELETE')
                <h2 class="font-serif text-2xl font-semibold text-lagoon-950">Delete <span x-text="target.name"></span>?</h2>
                <p class="mt-2 text-sm text-gray-600">The chatbot stops quoting it right away. To pause it instead, edit the rule and switch it off.</p>
                <div class="mt-6 flex justify-end gap-3">
                    <x-secondary-button x-on:click="$dispatch('close')">Keep it</x-secondary-button>
                    <x-danger-button>Delete rule</x-danger-button>
                </div>
            </form>
        </x-modal>
    </div>
</x-app-layout>
