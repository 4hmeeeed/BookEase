<x-app-layout>
    <x-slot name="header">
        <x-page-header eyebrow="Chatbot audit log" title="Inquiry #{{ $inquiry->id }}">
            {{ $inquiry->created_at->format('l, M j, Y · g:i A') }} ·
            @if ($inquiry->is_admin_test)
                Admin test{{ $inquiry->user ? ' by '.$inquiry->user->name : '' }}
            @else
                {{ $inquiry->user ? $inquiry->user->name.' ('.$inquiry->user->email.')' : 'Visitor (not signed in)' }}
            @endif
        </x-page-header>
    </x-slot>

    <div class="mx-auto grid max-w-7xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-[1fr_26rem] lg:px-8">
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <a href="{{ route('admin.chatbot.index') }}" class="link-underline text-sm font-semibold text-lagoon-800">← Back to the log</a>
                @if ($inquiry->session_id && ! $inquiry->is_admin_test)
                    <a href="{{ route('staff.chats.show', $inquiry->session_id) }}" class="btn-ghost">Open as live chat</a>
                @endif
            </div>

            <section class="card animate-fade-up p-6">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="eyebrow">This exchange</h2>
                    @if ($inquiry->for_staff)
                        <span class="badge badge-checked-in">Sent to staff</span>
                    @elseif ($inquiry->was_fallback)
                        <span class="badge badge-rejected">Fallback text shown</span>
                    @else
                        <span class="badge badge-confirmed">Answered by the model</span>
                    @endif
                </div>

                <p class="mt-4 text-xs font-semibold uppercase tracking-wider text-gray-500">Question</p>
                <p class="mt-1 whitespace-pre-line break-words text-gray-900">{{ $inquiry->question }}</p>

                @if ($inquiry->was_fallback && $inquiry->failure_reason)
                    <div class="mt-5 rounded-lg border border-coral-200 bg-coral-50 p-4">
                        <p class="text-xs font-semibold uppercase tracking-wider text-coral-800">Why it failed{{ $inquiry->failureTag() ? ': '.$inquiry->failureTag() : '' }}</p>
                        <ul class="mt-1.5 space-y-0.5 font-mono text-xs text-coral-900">
                            @foreach ($inquiry->attempts() as $attempt)
                                <li class="break-words">{{ $attempt }}</li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-xs text-coral-900/80">
                            @switch($inquiry->failureTag())
                                @case('Rate-limited') The AI service’s free limit for this key ran out for now (Groq counts per minute and per day). It resets by itself; meanwhile the next model or provider takes over. @break
                                @case('Timed out') The model took longer than the time limit (GROQ_TIMEOUT, GEMINI_TIMEOUT). It usually passes; less thinking (GROQ_REASONING_EFFORT=low, GEMINI_THINKING=low) helps. @break
                                @case('Empty answer') The model used its whole budget thinking. Lower GROQ_REASONING_EFFORT or GEMINI_THINKING, or raise GROQ_MAX_OUTPUT_TOKENS or GEMINI_MAX_OUTPUT_TOKENS. @break
                                @case('Overloaded') The AI service’s servers were overloaded. It usually passes within minutes. @break
                                @case('No connection') The website couldn’t reach the AI service at that moment. @break
                                @case('Model retired') That model name no longer exists. Pick one from “Check now” and update GROQ_MODEL or GEMINI_MODEL in the site settings. @break
                                @case('Request refused') The AI service refused the request, often because of the API key or a setting. “Check now” shows which. @break
                                @case('Safety filter') The AI service’s safety filter blocked the answer. @break
                                @case('Not set up') No AI API key is set, or the assistant is switched off (GROQ_API_KEY, GEMINI_API_KEY, CHATBOT_ENABLED in the site settings). @break
                                @default The assistant’s safety checks held this answer back.
                            @endswitch
                        </p>
                    </div>
                @endif
                @if (! $inquiry->was_fallback && $inquiry->failure_reason)
                    <div class="mt-5 rounded-lg border border-sand-300 bg-sand-50 p-4">
                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Tries before this answer</p>
                        <ul class="mt-1.5 space-y-0.5 font-mono text-xs text-gray-700">
                            @foreach ($inquiry->attempts() as $attempt)
                                <li class="break-words">{{ $attempt }}</li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-xs text-gray-600">The first model didn’t answer, so a backup did. Use “Check now” on the log page to see which models are answering right now.</p>
                    </div>
                @endif
                @if ($inquiry->answered_by || $inquiry->response_ms)
                    <p class="mt-3 text-xs text-gray-500">
                        {{ $inquiry->answered_by ? 'Answered by '.$inquiry->answered_by : 'The AI was asked' }}{{ $inquiry->response_ms !== null ? ' in '.number_format($inquiry->response_ms / 1000, 1).' s' : '' }}
                    </p>
                @endif

                <p class="mt-5 text-xs font-semibold uppercase tracking-wider text-gray-500">Answer</p>
                <p class="mt-1 whitespace-pre-line break-words rounded-2xl bg-sand-50 p-4 text-gray-800">{{ $inquiry->for_staff ? 'No assistant answer: the owner or staff had taken over this chat. Open it as a live chat to see their replies.' : $inquiry->response }}</p>
            </section>

            @if ($conversation->count() > 1)
                <section class="card animate-fade-up p-6 [animation-delay:80ms]">
                    <h2 class="eyebrow">Same chat (within 2 hours)</h2>
                    <ol class="mt-4 space-y-4">
                        @foreach ($conversation as $turn)
                            <li @class(['rounded-2xl p-4', 'bg-lagoon-50 ring-2 ring-lagoon-300' => $turn->id === $inquiry->id, 'bg-sand-50' => $turn->id !== $inquiry->id])>
                                <p class="text-xs text-gray-500">{{ $turn->created_at->format('g:i:s A') }} @if ($turn->was_fallback) · <span class="font-semibold text-coral-700">fallback</span> @endif</p>
                                <p class="mt-1 font-semibold text-gray-900">{{ $turn->question }}</p>
                                <p class="mt-1 whitespace-pre-line text-sm text-gray-700">{{ $turn->response }}</p>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif
        </div>

        <aside class="card h-fit animate-fade-up p-6 [animation-delay:120ms] lg:sticky lg:top-24" x-data="{ open: false }">
            <h2 class="eyebrow">Resort data given to the model</h2>
            <p class="mt-2 text-sm text-gray-600">The exact records the assistant could see when it answered. If an answer is wrong or incomplete, check whether the information was here.</p>
            <button type="button" @click="open = !open" class="btn-ghost mt-4 w-full justify-center" :aria-expanded="open.toString()">
                <span x-text="open ? 'Hide context' : 'Show context'">Show context</span>
            </button>
            <pre x-show="open" x-cloak x-transition.opacity.duration.200ms
                 class="mt-4 max-h-[60vh] overflow-auto whitespace-pre-wrap break-words rounded-2xl bg-lagoon-950 p-4 font-mono text-xs leading-relaxed text-lagoon-50">{{ $inquiry->context_snapshot ?? '(no context recorded)' }}</pre>
        </aside>
    </div>
</x-app-layout>
