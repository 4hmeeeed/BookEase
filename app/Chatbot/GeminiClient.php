<?php

namespace App\Chatbot;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Google Gemini's generateContent REST endpoint. Text only: no tools or
 * function calling. The key goes in the x-goog-api-key header, never the URL.
 * Trying backup models and noting each attempt is ModelClient's job.
 */
class GeminiClient extends ModelClient
{
    /** Finish reasons that mean the answer was withheld by Google's filters. */
    private const BLOCKED_FINISH = ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'RECITATION', 'IMAGE_SAFETY'];

    /** Harm categories blocked at medium probability and above. */
    private const SAFETY_CATEGORIES = [
        'HARM_CATEGORY_HARASSMENT',
        'HARM_CATEGORY_HATE_SPEECH',
        'HARM_CATEGORY_SEXUALLY_EXPLICIT',
        'HARM_CATEGORY_DANGEROUS_CONTENT',
    ];

    /** HTTP statuses another model may not have: not found/retired, rate limited, overloaded. */
    private const BUSY_STATUSES = [404, 408, 429, 500, 502, 503, 504];

    /**
     * @param  list<string>  $fallbackModels  tried in order when a model is busy
     * @param  int  $totalTimeout  seconds for all attempts together
     */
    public function __construct(
        ?string $apiKey,
        string $model,
        private readonly string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta',
        int $timeout = 20,
        private readonly int $maxOutputTokens = 1024,
        array $fallbackModels = [],
        int $totalTimeout = 40,
        private readonly string $thinking = '',
    ) {
        parent::__construct($apiKey, $model, $fallbackModels, $timeout, $totalTimeout);
    }

    public function name(): string
    {
        return 'Gemini';
    }

    public function keySetting(): string
    {
        return 'GEMINI_API_KEY';
    }

    /** Gemini text models this key can ask (generateContent): candidates for GEMINI_FALLBACK_MODELS. */
    public function availableModels(): array
    {
        $names = [];
        $pageToken = null;

        for ($page = 0; $page < 5; $page++) {
            try {
                $response = Http::withHeaders(['x-goog-api-key' => $this->apiKey])
                    ->acceptJson()
                    ->connectTimeout(5)
                    ->timeout(10)
                    ->get(rtrim($this->baseUrl, '/').'/models', array_filter(['pageSize' => 1000, 'pageToken' => $pageToken]));
            } catch (ConnectionException) {
                throw new LanguageModelUnavailable('could not connect');
            }

            if ($response->failed()) {
                throw new LanguageModelUnavailable($this->httpError($response));
            }

            foreach ((array) $response->json('models', []) as $model) {
                $name = Str::after((string) ($model['name'] ?? ''), 'models/');

                if (str_starts_with($name, 'gemini')
                    && in_array('generateContent', (array) ($model['supportedGenerationMethods'] ?? []), true)
                    && ! preg_match('/embed|tts|image|audio|live|robotics|computer-use/i', $name)) {
                    $names[] = $name;
                }
            }

            $pageToken = $response->json('nextPageToken');

            if (! is_string($pageToken) || $pageToken === '') {
                break;
            }
        }

        $names = array_values(array_unique($names));
        rsort($names, SORT_NATURAL);

        return $names;
    }

    /** "HTTP 503 UNAVAILABLE": the status and Google's error code word only; its message text may quote the key. */
    private function httpError(Response $response): string
    {
        $code = $response->json('error.status');

        return 'HTTP '.$response->status().(is_string($code) && preg_match('/^[A-Z_]{3,40}$/', $code) ? ' '.$code : '');
    }

    /** thinkingConfig for generationConfig: a number is a token budget, a word a thinking level. */
    private function thinkingConfig(): ?array
    {
        $thinking = trim($this->thinking);

        return match (true) {
            $thinking === '' => null,
            ctype_digit($thinking) => ['thinkingBudget' => (int) $thinking],
            default => ['thinkingLevel' => $thinking],
        };
    }

    protected function send(string $model, string $systemInstruction, array $turns, int $timeout): string
    {
        $url = rtrim($this->baseUrl, '/').'/models/'.rawurlencode($model).':generateContent';

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $this->apiKey])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout($timeout)
                ->post($url, [
                    'system_instruction' => ['parts' => [['text' => $systemInstruction]]],
                    'contents' => array_map(
                        fn (array $turn) => ['role' => $turn['role'], 'parts' => [['text' => $turn['text']]]],
                        $turns,
                    ),
                    'generationConfig' => array_filter([
                        'temperature' => 0.2,
                        'maxOutputTokens' => $this->maxOutputTokens,
                        'thinkingConfig' => $this->thinkingConfig(),
                    ], fn ($value) => $value !== null),
                    // Explicit, so a change in Google's defaults can't loosen them.
                    'safetySettings' => array_map(
                        fn (string $category) => ['category' => $category, 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
                        self::SAFETY_CATEGORIES,
                    ),
                ]);
        } catch (ConnectionException $e) {
            throw $this->connectionFailed($e, $timeout);
        }

        if ($response->failed()) {
            throw $this->failedStatus($response->status(), $this->httpError($response), self::BUSY_STATUSES);
        }

        if ($response->json('promptFeedback.blockReason')) {
            throw new LanguageModelRefused('question blocked: '.$response->json('promptFeedback.blockReason'));
        }

        $candidate = $response->json('candidates.0');
        $finish = $candidate['finishReason'] ?? null;

        if (in_array($finish, self::BLOCKED_FINISH, true)) {
            throw new LanguageModelRefused("answer blocked: {$finish}");
        }

        // Skip "thought" parts some models return alongside the answer.
        $text = collect($candidate['content']['parts'] ?? [])
            ->reject(fn ($part) => ! empty($part['thought']))
            ->pluck('text')
            ->filter(fn ($t) => is_string($t))
            ->implode('');

        $text = trim($text);

        if ($text === '') {
            throw new LanguageModelBusy('empty answer'.($finish ? " ({$finish})" : ''));
        }

        return $text;
    }
}
