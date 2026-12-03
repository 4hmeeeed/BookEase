<?php

namespace App\Chatbot;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Groq's OpenAI-compatible chat completions endpoint (free plan: no card).
 * Text only: no tools. The key goes in the Authorization header, never the
 * URL. Groq's docs: inference requests aren't kept by default and aren't used
 * for training. Trying backup models and noting each attempt is ModelClient's job.
 */
class GroqClient extends ModelClient
{
    /**
     * Statuses another model or provider may not have: retired model, a request
     * too large for this model's per-minute limit (413), rate limited, capacity
     * (498), overloaded.
     */
    private const BUSY_STATUSES = [404, 408, 413, 429, 498, 500, 502, 503, 504];

    /**
     * @param  list<string>  $fallbackModels  tried in order when a model is busy
     * @param  string  $reasoningEffort  low/medium/high for reasoning models such as gpt-oss; empty = not sent
     */
    public function __construct(
        ?string $apiKey,
        string $model,
        private readonly string $baseUrl = 'https://api.groq.com/openai/v1',
        int $timeout = 15,
        private readonly int $maxOutputTokens = 1024,
        array $fallbackModels = [],
        int $totalTimeout = 40,
        private readonly string $reasoningEffort = 'low',
    ) {
        parent::__construct($apiKey, $model, $fallbackModels, $timeout, $totalTimeout);
    }

    public function name(): string
    {
        return 'Groq';
    }

    public function keySetting(): string
    {
        return 'GROQ_API_KEY';
    }

    public function label(string $model): string
    {
        return "Groq {$model}";
    }

    /** Groq's chat models this key can use, without speech, guard and vision-only models. */
    public function availableModels(): array
    {
        try {
            $response = Http::withToken((string) $this->apiKey)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->get(rtrim($this->baseUrl, '/').'/models');
        } catch (ConnectionException) {
            throw new LanguageModelUnavailable('could not connect');
        }

        if ($response->failed()) {
            throw new LanguageModelUnavailable($this->httpError($response));
        }

        $names = collect((array) $response->json('data', []))
            ->reject(fn ($model) => ($model['active'] ?? true) === false)
            ->pluck('id')
            ->filter(fn ($id) => is_string($id) && ! preg_match('/whisper|tts|guard|playai|orpheus|distil/i', $id))
            ->unique()
            ->values()
            ->all();

        rsort($names, SORT_NATURAL);

        return $names;
    }

    protected function send(string $model, string $systemInstruction, array $turns, int $timeout): string
    {
        $effort = trim($this->reasoningEffort);

        try {
            $response = Http::withToken((string) $this->apiKey)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout($timeout)
                ->post(rtrim($this->baseUrl, '/').'/chat/completions', array_filter([
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemInstruction],
                        ...array_map(
                            fn (array $turn) => ['role' => $turn['role'] === 'model' ? 'assistant' : 'user', 'content' => $turn['text']],
                            $turns,
                        ),
                    ],
                    'temperature' => 0.2,
                    // Reasoning counts against this too, so it covers a short think plus a 120-word answer.
                    'max_completion_tokens' => $this->maxOutputTokens,
                    'reasoning_effort' => $effort === '' ? null : $effort,
                    // Only the answer comes back, not the model's working.
                    'include_reasoning' => $effort === '' ? null : false,
                ], fn ($value) => $value !== null));
        } catch (ConnectionException $e) {
            throw $this->connectionFailed($e, $timeout);
        }

        if ($response->failed()) {
            throw $this->failedStatus($response->status(), $this->httpError($response), self::BUSY_STATUSES);
        }

        $choice = $response->json('choices.0');
        $finish = is_array($choice) ? ($choice['finish_reason'] ?? null) : null;

        if ($finish === 'content_filter') {
            throw new LanguageModelRefused('answer blocked: content_filter');
        }

        $text = is_array($choice) ? trim((string) ($choice['message']['content'] ?? '')) : '';

        if ($text === '') {
            throw new LanguageModelBusy('empty answer'.(is_string($finish) ? " ({$finish})" : ''));
        }

        return $text;
    }

    /** "HTTP 429 RATE_LIMIT_EXCEEDED": the status and Groq's error code only; its message text can quote limits and IDs. */
    private function httpError(Response $response): string
    {
        $code = $response->json('error.code') ?? $response->json('error.type');

        return 'HTTP '.$response->status().(is_string($code) && preg_match('/^[a-z_]{3,40}$/i', $code) ? ' '.strtoupper($code) : '');
    }
}
