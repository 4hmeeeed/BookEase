{{--
    "AI connection": the order the assistant asks its providers and models
    (Groq, then Gemini as backup), and on "Check now" whether each answers
    right now, plus the other text models each key can use. Results come from
    ChatInquiryController::checkConnection via the session.
--}}
@inject('chain', 'App\Chatbot\LanguageModelChain')
@php
    $check = session('ai_check');
    $asked = collect($chain->clients())->filter->isConfigured()
        ->flatMap(fn ($client) => array_map(fn ($model) => $client->label($model), $client->models()));
    $skipped = collect($chain->clients())->reject->isConfigured();
    $mono = fn (string $text) => '<span class="font-mono text-xs text-lagoon-900">'.e($text).'</span>';
@endphp

<section class="card mt-6 p-5" aria-labelledby="ai-check-title">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <h2 id="ai-check-title" class="font-serif text-lg font-semibold text-lagoon-950">AI connection</h2>
            <p class="mt-0.5 text-sm text-gray-600">
                @if ($asked->isNotEmpty())
                    The assistant asks {!! $asked->map($mono)->join(', then ') !!}.
                @else
                    No AI API key is set yet, so guests get the “contact the resort” reply.
                @endif
                @foreach ($skipped as $client)
                    {{ $client->name() }} has no API key yet ({{ $client->keySetting() }}), so it is skipped.
                @endforeach
                If answers fall back, check whether each one is answering right now.
            </p>
        </div>
        <form method="POST" action="{{ route('admin.chatbot.check-connection') }}" class="shrink-0">
            @csrf
            <button type="submit" class="btn-light">Check now</button>
        </form>
    </div>

    @if (is_array($check) && isset($check['providers']))
        <div class="mt-4 border-t border-sand-200 pt-4 text-sm" role="status">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Checked at {{ $check['at'] }}</p>
            @foreach ($check['providers'] as $provider)
                <div class="mt-3">
                    <p class="font-semibold text-lagoon-950">{{ $provider['name'] }}</p>
                    @if (isset($provider['error']))
                        <p class="mt-1 text-coral-800">{{ $provider['error'] }}</p>
                    @else
                        <ul class="mt-1 space-y-1">
                            @foreach ($provider['models'] as $model => $outcome)
                                <li class="flex flex-wrap items-baseline gap-x-2">
                                    <span class="font-mono text-xs text-lagoon-950">{{ $model }}</span>
                                    <span @class(['font-semibold', 'text-lagoon-700' => str_starts_with($outcome, 'answered'), 'text-coral-700' => ! str_starts_with($outcome, 'answered')])>{{ $outcome }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if (isset($provider['available']))
                            <p class="mt-2 text-xs font-semibold uppercase tracking-wider text-gray-500">Text models this key can use ({{ count($provider['available']) }})</p>
                            <p class="mt-1 break-words font-mono text-xs leading-relaxed text-gray-700">{{ implode(', ', $provider['available']) ?: 'none' }}</p>
                        @elseif (isset($provider['list_error']))
                            <p class="mt-2 text-xs text-gray-600">Couldn’t list the models: {{ $provider['list_error'] }}</p>
                        @endif
                    @endif
                </div>
            @endforeach
            @if (collect($check['providers'])->pluck('models')->flatten()->contains(fn ($outcome) => str_contains($outcome, 'HTTP 503') || str_contains($outcome, 'HTTP 429')))
                <p class="mt-3 text-xs leading-relaxed text-gray-600">
                    HTTP 503 means the service is turning requests away because the model is in high demand; HTTP 429 means this key’s free limit is used up for now.
                    The assistant moves on to the next model or provider by itself. To change the order, edit GROQ_FALLBACK_MODELS, GEMINI_FALLBACK_MODELS or CHATBOT_PROVIDERS in the site settings.
                </p>
            @endif
        </div>
    @endif
</section>
