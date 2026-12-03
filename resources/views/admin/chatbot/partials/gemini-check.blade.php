{{--
    "Gemini connection": which models the assistant asks, and on "Check now"
    whether Google answers each one right now, plus the other text models the
    key can use (candidates for GEMINI_FALLBACK_MODELS). Results come from
    ChatInquiryController::checkGemini via the session.
--}}
@php
    $check = session('gemini_check');
    $primary = (string) config('services.gemini.model');
    $backups = array_values((array) config('services.gemini.fallback_models', []));
@endphp

<section class="card mt-6 p-5" aria-labelledby="gemini-check-title">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <h2 id="gemini-check-title" class="font-serif text-lg font-semibold text-lagoon-950">Gemini connection</h2>
            <p class="mt-0.5 text-sm text-gray-600">
                The assistant asks {!! collect([$primary, ...$backups])->map(fn ($model) => '<span class="font-mono text-xs text-lagoon-900">'.e($model).'</span>')->join(', then ') !!}.
                If answers fall back, check whether Google is answering right now.
            </p>
        </div>
        <form method="POST" action="{{ route('admin.chatbot.check-gemini') }}" class="shrink-0">
            @csrf
            <button type="submit" class="btn-light">Check now</button>
        </form>
    </div>

    @if (is_array($check))
        <div class="mt-4 border-t border-sand-200 pt-4 text-sm" role="status">
            @if (isset($check['error']))
                <p class="text-coral-800">{{ $check['error'] }}</p>
            @else
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Checked at {{ $check['at'] }}</p>
                <ul class="mt-2 space-y-1">
                    @foreach ($check['models'] as $model => $outcome)
                        <li class="flex flex-wrap items-baseline gap-x-2">
                            <span class="font-mono text-xs text-lagoon-950">{{ $model }}</span>
                            <span @class(['font-semibold', 'text-lagoon-700' => str_starts_with($outcome, 'answered'), 'text-coral-700' => ! str_starts_with($outcome, 'answered')])>{{ $outcome }}</span>
                        </li>
                    @endforeach
                </ul>
                @if (collect($check['models'])->contains(fn ($outcome) => str_contains($outcome, 'HTTP 503') || str_contains($outcome, 'HTTP 429')))
                    <p class="mt-2 text-xs leading-relaxed text-gray-600">
                        HTTP 503 means Google is turning requests away because the model is in high demand; HTTP 429 means this key’s quota is used up.
                        Backup models from another family (from the list below) in GEMINI_FALLBACK_MODELS help, and so does turning on billing for the key in Google AI Studio.
                    </p>
                @endif
                @if (isset($check['available']))
                    <p class="mt-3 text-xs font-semibold uppercase tracking-wider text-gray-500">Text models this key can use ({{ count($check['available']) }})</p>
                    <p class="mt-1 break-words font-mono text-xs leading-relaxed text-gray-700">{{ implode(', ', $check['available']) ?: 'none' }}</p>
                @elseif (isset($check['list_error']))
                    <p class="mt-3 text-xs text-gray-600">Couldn’t list the models: {{ $check['list_error'] }}</p>
                @endif
            @endif
        </div>
    @endif
</section>
