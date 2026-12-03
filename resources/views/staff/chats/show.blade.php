<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('staff.chats.index') }}" class="link-underline text-sm">&larr; Live chats</a>
        <div class="mt-3"><x-page-header eyebrow="Live chat" title="Guest conversation" /></div>
    </x-slot>

    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8"
         x-data="liveDesk({
             items: @js($items),
             live: @js($live),
             feedUrl: @js(route('staff.chats.feed', $chat)),
             takeOverUrl: @js(route('staff.chats.take-over', $chat)),
             replyUrl: @js(route('staff.chats.reply', $chat)),
             releaseUrl: @js(route('staff.chats.release', $chat)),
         })">

        {{-- Who is answering --}}
        <div class="card flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
            <p class="flex items-center gap-2 text-sm" role="status" aria-live="polite">
                <span class="relative flex h-2.5 w-2.5" aria-hidden="true">
                    <span x-show="live" class="absolute inline-flex h-full w-full animate-ping rounded-full bg-ocean-400 opacity-70 motion-reduce:animate-none"></span>
                    <span class="relative inline-flex h-2.5 w-2.5 rounded-full" :class="live ? 'bg-ocean-500' : 'bg-gray-400'"></span>
                </span>
                <span x-show="!live" class="text-gray-700">The assistant is answering this guest.</span>
                <span x-show="live" x-cloak class="font-semibold text-lagoon-950"
                      x-text="live?.mine ? 'You’re answering. The guest sees “You’re now chatting with ' + (live.by === 'Owner' ? 'the owner' : 'resort staff') + '”.' : (live?.by + ' (' + live?.name + ') is answering.')"></span>
            </p>
            <div class="flex shrink-0 gap-2">
                <button type="button" x-show="!live" @click="takeOver()" :disabled="busy" class="btn-coral">Take over the chat</button>
                <button type="button" x-show="live" x-cloak @click="release()" :disabled="busy" class="btn-ghost">Hand back to the assistant</button>
            </div>
        </div>
        <p class="mt-2 px-1 text-xs text-gray-500">If no one replies for {{ $lapseMinutes }} minutes, the assistant answers the guest again.</p>

        {{-- Conversation --}}
        <div x-ref="log" class="card mt-6 max-h-[60vh] space-y-3 overflow-y-auto p-4 sm:p-5" role="log" aria-live="polite" aria-label="Conversation">
            <template x-for="item in items" :key="item.key">
                <div class="flex animate-fade-up [animation-duration:.35s]" :class="item.kind === 'guest' ? 'justify-start' : 'justify-end'">
                    <div class="max-w-[85%]">
                        <p class="mb-1 px-1 text-[11px] font-semibold uppercase tracking-wider text-gray-500"
                           :class="item.kind === 'guest' ? '' : 'text-right'"
                           x-text="(item.kind === 'guest' ? 'Guest' : item.from) + ' · ' + time(item.at)"></p>
                        <div class="whitespace-pre-line break-words rounded-2xl px-3.5 py-2.5 text-sm leading-relaxed"
                             :class="{
                                'rounded-tl-md border border-sand-200 bg-white text-gray-800 shadow-sm': item.kind === 'guest',
                                'rounded-tr-md bg-sand-100 text-gray-700': item.kind === 'bot',
                                'rounded-tr-md bg-lagoon-800 text-cream': item.kind === 'staff',
                             }"
                             x-text="item.text"></div>
                    </div>
                </div>
            </template>
            <noscript>
                @foreach ($items as $item)
                    <p class="text-sm"><strong>{{ $item['kind'] === 'guest' ? 'Guest' : $item['from'] }}:</strong> {{ $item['text'] }}</p>
                @endforeach
            </noscript>
        </div>

        {{-- Reply --}}
        <form @submit.prevent="send()" class="card mt-4 p-3">
            <label for="live-reply" class="sr-only">Your reply</label>
            <div class="flex items-end gap-2">
                <textarea id="live-reply" x-ref="input" x-model="draft" rows="2" maxlength="1000"
                          @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); send(); }"
                          placeholder="Type a reply to the guest… (sending one takes over the chat)"
                          class="field min-h-[3rem] flex-1 resize-y text-sm"></textarea>
                <button type="submit" :disabled="sending || !draft.trim()" class="btn-primary h-12 shrink-0">Send</button>
            </div>
            <p x-show="error" x-cloak x-text="error" class="mt-2 text-sm text-coral-700" role="alert"></p>
            <p class="mt-2 px-1 text-xs text-gray-500">Plain text. Never ask for passwords, OTPs, MPINs or card numbers.</p>
        </form>
    </div>
</x-app-layout>
