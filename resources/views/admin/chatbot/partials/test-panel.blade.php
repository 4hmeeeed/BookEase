{{--
    "Test the assistant": the owner asks the same assistant guests use, with the
    same live data and guardrails. Exchanges are logged as admin tests and never
    count as missed guest questions. Answers render with x-text only.
--}}
@php
    $tryQuestions = [
        'We are 5 people, which cottage fits us?',
        'Is anything free next weekend?',
        'How do I pay?',
        'Unsaon pag-book?',
    ];
@endphp

<aside id="test-assistant" aria-labelledby="test-assistant-title"
       x-data="chatbot({
           endpoint: @js(route('admin.chatbot.try')),
           resetEndpoint: @js(route('admin.chatbot.try.reset')),
           storageKey: 'bookease.chat.admin.v1',
           maxLength: @js((int) config('bookease.chatbot.max_question_length', 500)),
       })"
       class="card flex max-h-[min(40rem,calc(100dvh-8rem))] animate-fade-up flex-col overflow-hidden p-0 [animation-delay:120ms] lg:sticky lg:top-24">

    {{-- Header and form keep their size; only the conversation scrolls. --}}
    <header class="relative shrink-0 overflow-hidden bg-lagoon-950 px-5 pb-4 pt-5 text-cream">
        <div class="graticule pointer-events-none absolute inset-0 text-cream/[0.06]" aria-hidden="true"></div>
        <div class="relative flex items-start justify-between gap-3">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-lagoon-100/70">Chat as admin</p>
                <h2 id="test-assistant-title" class="font-serif text-2xl">Test the assistant</h2>
                <p class="mt-0.5 text-xs text-lagoon-100/80">Same answers guests get, from today’s live records. Logged as an admin test.</p>
            </div>
            <button type="button" x-show="messages.length" x-cloak @click="reset()"
                    class="rounded-md p-2 text-lagoon-100 transition-[background-color,color,transform] duration-200 hover:bg-lagoon-900 hover:text-cream active:scale-90"
                    title="Start over" aria-label="Start a new test chat">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v6h6M20 20v-6h-6M5.5 15a7 7 0 0 0 12.4 2.1M18.5 9A7 7 0 0 0 6.1 6.9" /></svg>
            </button>
        </div>
    </header>

    <div x-ref="log" role="log" aria-live="polite" aria-relevant="additions"
         class="min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain bg-cream px-4 py-4">

        <div x-show="!messages.length" class="space-y-3">
            <p class="text-sm leading-relaxed text-gray-600">Ask what a guest would ask. Try one of these:</p>
            <div class="flex flex-wrap gap-2">
                @foreach ($tryQuestions as $question)
                    <button type="button" @click="ask(@js($question))"
                            class="rounded-md border border-lagoon-950/10 bg-white px-3 py-1.5 text-left text-xs font-semibold text-lagoon-800 transition-colors duration-200 hover:border-lagoon-300 hover:bg-lagoon-50 active:scale-[.98]">
                        {{ $question }}
                    </button>
                @endforeach
            </div>
        </div>

        <template x-for="message in messages" :key="message.id">
            <div class="flex animate-fade-up [animation-duration:.4s]" :class="message.role === 'user' ? 'justify-end' : ''">
                <div class="max-w-[88%]">
                    <div class="whitespace-pre-line break-words rounded-2xl px-3.5 py-2.5 text-sm leading-relaxed"
                         :class="{
                            'rounded-br-md bg-lagoon-800 text-cream': message.role === 'user',
                            'rounded-tl-md border border-sand-200 bg-white text-gray-800 shadow-sm': message.role === 'bot' && !message.fallback,
                            'rounded-tl-md border border-sand-300 bg-sand-50 text-gray-800': message.role === 'bot' && message.fallback,
                            'rounded-tl-md border border-coral-200 bg-coral-50 text-coral-900': message.role === 'error',
                         }"
                         x-text="message.text"></div>
                    <p x-show="message.role === 'bot' && message.fallback" x-cloak class="mt-1 pl-1 text-[11px] font-semibold text-coral-700">
                        Fallback: a guest would see this fixed reply.
                    </p>
                </div>
            </div>
        </template>

        <div x-show="sending" x-cloak class="flex" role="status">
            <div class="rounded-2xl rounded-tl-md border border-sand-200 bg-white px-4 py-3 shadow-sm">
                <div class="flex items-center gap-1" aria-hidden="true">
                    <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-lagoon-500 motion-reduce:animate-none"></span>
                    <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-lagoon-500 [animation-delay:120ms] motion-reduce:animate-none"></span>
                    <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-lagoon-500 [animation-delay:240ms] motion-reduce:animate-none"></span>
                </div>
                <p x-show="slow" x-cloak class="mt-2 max-w-[15rem] text-xs leading-snug text-gray-500">Still checking the records. This can take up to half a minute.</p>
                <span class="sr-only" x-text="slow ? 'Still checking the records.' : 'The assistant is checking.'"></span>
            </div>
        </div>
    </div>

    <form @submit.prevent="send()" class="shrink-0 border-t border-sand-200 bg-white px-3 pb-3 pt-3">
        <div class="flex items-end gap-2">
            <label for="test-assistant-input" class="sr-only">Test question</label>
            <textarea id="test-assistant-input" x-ref="input" x-model="draft" rows="1"
                      :maxlength="maxLength"
                      @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); send(); }"
                      @input="$el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 112) + 'px'"
                      placeholder="Ask as a guest would…"
                      class="field max-h-28 min-h-[2.75rem] flex-1 resize-none !py-2.5 text-sm"></textarea>
            <button type="submit" :disabled="sending || !draft.trim()"
                    class="grid h-11 w-11 shrink-0 place-items-center rounded-md bg-lagoon-800 text-cream transition-[background-color,transform,opacity,box-shadow] duration-200 ease-out-soft hover:bg-lagoon-700 active:scale-90 active:shadow-press disabled:cursor-not-allowed disabled:opacity-40"
                    aria-label="Send test question">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h13M13 6l6 6-6 6" /></svg>
            </button>
        </div>
        <p class="mt-2 px-1 text-[11px] leading-snug text-gray-500">Test chats show in the log under “Admin tests” after you refresh. They don’t count toward guest stats or missed-question alerts.</p>
    </form>
</aside>
