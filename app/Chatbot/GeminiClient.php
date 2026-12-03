<?php

namespace App\Chatbot;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * Thin wrapper around the Gemini generateContent REST endpoint.
 * It has no tools or function calling: the model can only return text.
 *
 * When the configured model is overloaded, timing out or retired, the same
 * request goes to the next fallback model, within an overall time budget.
 * A failed connection gets one quick retry on the same model first; an
 * overloaded model (503) only when it is the last one left.
 *
 * Every attempt is noted (model, outcome, seconds) for the chatbot log, since
 * the live host keeps no log file: lastAttempts() and answeredBy().
 */
class GeminiClient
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

    /** Don't start another model with less time than this left in the budget. */
    private const MIN_ATTEMPT_SECONDS = 3;

    /** Retry the same model only with this much time left. */
    private const MIN_RETRY_SECONDS = 8;

    /** @var list<string> */
    private array $attempts = [];

    private ?string $answeredBy = null;

    /**
     * @param  list<string>  $fallbackModels  tried in order when a model is busy
     * @param  int  $totalTimeout  seconds for all attempts together
     */
    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta',
        private readonly int $timeout = 20,
        private readonly int $maxOutputTokens = 1024,
        private readonly array $fallbackModels = [],
        private readonly int $totalTimeout = 40,
        private readonly string $thinking = '',
    ) {}

    /**
     * What happened on the last generate() call, one line per attempt, e.g.
     * "gemini-x: HTTP 429 RESOURCE_EXHAUSTED (0.6 s)". No keys or response text.
     *
     * @return list<string>
     */
    public function lastAttempts(): array
    {
        return $this->attempts;
    }

    /** The model that gave the last answer, if any. */
    public function answeredBy(): ?string
    {
        return $this->answeredBy;
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    /**
     * @param  list<array{role: 'user'|'model', text: string}>  $turns
     *
     * @throws LanguageModelUnavailable
     * @throws LanguageModelRefused
     */
    public function generate(string $systemInstruction, array $turns): string
    {
        $this->attempts = [];
        $this->answeredBy = null;

        if (! $this->isConfigured()) {
            throw new LanguageModelUnavailable('No Gemini API key is configured.');
        }

        $models = $this->models();
        $deadline = microtime(true) + $this->totalTimeout;
        $busy = null;

        foreach ($models as $i => $model) {
            for ($try = 1; $try <= 2; $try++) {
                $remaining = (int) floor($deadline - microtime(true));

                if (($i > 0 || $try > 1) && $remaining < self::MIN_ATTEMPT_SECONDS) {
                    break 2;
                }

                $started = microtime(true);

                try {
                    $text = $this->generateWith($model, $systemInstruction, $turns, max(1, min($this->timeout, $remaining)));
                    $this->note($model, 'answered', $started);
                    $this->answeredBy = $model;

                    return $text;
                } catch (LanguageModelBusy $e) {
                    $this->note($model, $e->getMessage(), $started);
                    $busy = $e;

                    $retry = $e->retrySameModel && (! $e->overloaded || ! isset($models[$i + 1]));

                    if ($try === 1 && $retry && $deadline - microtime(true) >= self::MIN_RETRY_SECONDS) {
                        Sleep::for(500)->milliseconds();

                        continue;
                    }

                    if (isset($models[$i + 1])) {
                        Log::info("Gemini model {$model} is busy; trying {$models[$i + 1]}.", ['reason' => $e->getMessage()]);
                    }

                    break;
                } catch (LanguageModelUnavailable|LanguageModelRefused $e) {
                    $this->note($model, $e->getMessage(), $started);

                    throw $e;
                }
            }
        }

        throw $busy ?? new LanguageModelUnavailable('No Gemini model is configured.');
    }

    /** @return list<string> the configured model, then its backups */
    public function models(): array
    {
        return array_values(array_unique(array_filter([$this->model, ...$this->fallbackModels])));
    }

    /**
     * The owner's connection check: one tiny question to each configured model.
     *
     * @return array<string, string> model => "answered (0.8 s)" or what went wrong
     */
    public function checkModels(): array
    {
        $results = [];

        foreach ($this->models() as $model) {
            $started = microtime(true);

            try {
                $this->generateWith($model, 'Reply with the single word OK.', [['role' => 'user', 'text' => 'Ping']], min($this->timeout, 15));
                $outcome = 'answered';
            } catch (LanguageModelUnavailable|LanguageModelRefused $e) {
                $outcome = $e->getMessage();
            }

            $results[$model] = sprintf('%s (%.1f s)', $outcome, microtime(true) - $started);
        }

        return $results;
    }

    /**
     * Gemini text models this key can ask (generateContent), newest names first:
     * candidates for GEMINI_FALLBACK_MODELS. Speech, image and embedding models are left out.
     *
     * @return list<string>
     *
     * @throws LanguageModelUnavailable
     */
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

    private function note(string $model, string $outcome, float $started): void
    {
        $this->attempts[] = sprintf('%s: %s (%.1f s)', $model, $outcome, microtime(true) - $started);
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

    /**
     * @param  list<array{role: 'user'|'model', text: string}>  $turns
     *
     * @throws LanguageModelBusy another model might answer
     * @throws LanguageModelUnavailable
     * @throws LanguageModelRefused
     */
    private function generateWith(string $model, string $systemInstruction, array $turns, int $timeout): string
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
            $timedOut = str_contains(strtolower($e->getMessage()), 'timed out');

            throw new LanguageModelBusy(
                $timedOut ? "timed out after {$timeout} s" : 'could not connect',
                retrySameModel: ! $timedOut,
                previous: $e,
            );
        }

        if ($response->failed()) {
            $status = $response->status();
            $message = $this->httpError($response);

            throw in_array($status, self::BUSY_STATUSES, true)
                ? new LanguageModelBusy($message, transient: $status !== 404, retrySameModel: $status === 503, overloaded: $status === 503)
                : new LanguageModelUnavailable($message);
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
