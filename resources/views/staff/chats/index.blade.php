<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Live chats">
            Guests chatting with the assistant in the last {{ $liveMinutes }} minutes. Open one to read it, and take over if a guest needs a person.
            <x-slot name="actions">
                <a href="{{ route('staff.chats.index') }}" class="btn-ghost">Refresh</a>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="card overflow-hidden" x-reveal>
            @if ($chats->isEmpty())
                <x-empty-state icon="compass">No one is chatting right now.</x-empty-state>
            @else
                <ul class="divide-y divide-sand-200" x-reveal.stagger>
                    @foreach ($chats as $chat)
                        <li>
                            <a href="{{ route('staff.chats.show', $chat['id']) }}"
                               class="group flex items-start gap-4 px-5 py-4 transition-colors duration-200 hover:bg-sand-50">
                                <span class="mt-1 grid h-9 w-9 shrink-0 place-items-center rounded-full bg-lagoon-100 text-sm font-semibold text-lagoon-800" aria-hidden="true">
                                    {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($chat['guest'], 0, 1)) }}
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="font-semibold text-lagoon-950">{{ $chat['guest'] }}</span>
                                        @if ($chat['live'])
                                            <span class="badge badge-checked-in"><span class="badge-dot is-live"></span>{{ $chat['live']['mine'] ? 'You’re answering' : $chat['live']['by'].' answering' }}</span>
                                        @else
                                            <span class="badge badge-checked-out"><span class="badge-dot"></span>Assistant</span>
                                        @endif
                                        @if ($chat['waiting'])
                                            <span class="badge badge-pending"><span class="badge-dot is-live"></span>Waiting for a reply</span>
                                        @endif
                                    </span>
                                    <span class="mt-1 block truncate text-sm text-gray-600">{{ $chat['last'] }}</span>
                                </span>
                                <time class="shrink-0 pt-1 text-xs text-gray-500" datetime="{{ $chat['at']->toIso8601String() }}">{{ $chat['at']->diffForHumans() }}</time>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
        <p class="mt-4 text-xs text-gray-500">Only chats still open on the guest’s screen can see your replies. If a guest has closed the page, they won’t get them.</p>
    </div>
</x-app-layout>
