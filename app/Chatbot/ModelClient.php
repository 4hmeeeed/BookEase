<?php

namespace App\Chatbot;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * One AI provider (Groq, Gemini): its models in order, and the shared rules
 * for trying them. When a model is overloaded, timing out or retired, the
 * same request goes to the next model, within an overall time budget. A
 * failed connection gets one quick retry on the same model first; an
 * overloaded model (503) only when nothing is left to try after it.
 *
 * Every attempt is noted (model, outcome, seconds) for the chatbot log, since
 * the live host keeps no log file: lastAttempts() and answeredBy().
 */
abstract class ModelClient implements LanguageModel
{
    /** Don't start another model with less time than this left in the budget. */
    public const MIN_ATTEMPT_SECONDS = 3;

    /** Retry the same model only with this much time left. */
    private const MIN_RETRY_SECONDS = 8;

    /** @var list<string> */
    private array $attempts = [];

    private ?string $answeredBy = null;

    /**
     * @param  list<string>  $fallbackModels  tried in order when a model is busy
     * @param  int  $timeout  seconds per attempt
     * @param  int  $totalTimeout  seconds for all attempts together
     */
    public function __construct(
        protected readonly ?string $apiKey,
        protected readonly string $model,
        protected readonly array $fallbackModels = [],
        protected readonly int $timeout = 20,
        protected readonly int $totalTimeout = 40,
    ) {}

    /** The provider's name, for the owner's log and settings: "Groq", "Gemini". */
    abstract public function name(): string;

    /** The settings line that holds this provider's key, e.g. GROQ_API_KEY. */
    abstract public function keySetting(): string;

    /**
     * Ask one model once.
     *
     * @param  list<array{role: 'user'|'model', text: string}>  $turns
     *
     * @throws LanguageModelBusy another model might answer
     * @throws LanguageModelUnavailable
     * @throws LanguageModelRefused
     */
    abstract protected function send(string $model, string $systemInstruction, array $turns, int $timeout): string;

    /** How a model is named in the log: Gemini's names speak for themselves, others get the provider in front. */
    public function label(string $model): string
    {
        return $model;
    }

    public function lastAttempts(): array
    {
        return $this->attempts;
    }

    public function answeredBy(): ?string
    {
        return $this->answeredBy;
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    /** @return list<string> the configured model, then its backups */
    public function models(): array
    {
        return array_values(array_unique(array_filter([$this->model, ...$this->fallbackModels])));
    }

    /**
     * @param  list<array{role: 'user'|'model', text: string}>  $turns
     * @param  float|null  $deadline  when a caller asking several providers must have its answer (microtime)
     * @param  bool  $moreAfter  another provider follows, so an overloaded last model isn't retried
     */
    public function generate(string $systemInstruction, array $turns, ?float $deadline = null, bool $moreAfter = false): string
    {
        $this->attempts = [];
        $this->answeredBy = null;

        if (! $this->isConfigured()) {
            throw new LanguageModelUnavailable("No {$this->name()} API key is configured.");
        }

        $models = $this->models();
        $deadline = min($deadline ?? INF, microtime(true) + $this->totalTimeout);
        $busy = null;

        foreach ($models as $i => $model) {
            for ($try = 1; $try <= 2; $try++) {
                $remaining = (int) floor($deadline - microtime(true));

                if (($i > 0 || $try > 1) && $remaining < self::MIN_ATTEMPT_SECONDS) {
                    break 2;
                }

                $started = microtime(true);

                try {
                    $text = $this->send($model, $systemInstruction, $turns, max(1, min($this->timeout, $remaining)));
                    $this->note($model, 'answered', $started);
                    $this->answeredBy = $this->label($model);

                    return $text;
                } catch (LanguageModelBusy $e) {
                    $this->note($model, $e->getMessage(), $started);
                    $busy = $e;

                    $lastChance = ! isset($models[$i + 1]) && ! $moreAfter;
                    $retry = $e->retrySameModel && (! $e->overloaded || $lastChance);

                    if ($try === 1 && $retry && $deadline - microtime(true) >= self::MIN_RETRY_SECONDS) {
                        Sleep::for(500)->milliseconds();

                        continue;
                    }

                    if (isset($models[$i + 1])) {
                        Log::info("{$this->label($model)} is busy; trying {$this->label($models[$i + 1])}.", ['reason' => $e->getMessage()]);
                    }

                    break;
                } catch (LanguageModelUnavailable|LanguageModelRefused $e) {
                    $this->note($model, $e->getMessage(), $started);

                    throw $e;
                }
            }
        }

        throw $busy ?? new LanguageModelUnavailable("No {$this->name()} model is configured.");
    }

    /**
     * The owner's connection check: one tiny question to each configured model.
     *
     * @param  float|null  $deadline  stop asking at this time (microtime); later models show as not checked
     * @return array<string, string> label => "answered (0.8 s)" or what went wrong
     */
    public function checkModels(?float $deadline = null): array
    {
        $results = [];

        foreach ($this->models() as $model) {
            $started = microtime(true);
            $timeout = min($this->timeout, 15);

            if ($deadline !== null) {
                $remaining = (int) floor($deadline - $started);

                if ($remaining < self::MIN_ATTEMPT_SECONDS) {
                    $results[$this->label($model)] = 'not checked: out of time';

                    continue;
                }

                $timeout = min($timeout, $remaining);
            }

            try {
                $this->send($model, 'Reply with the single word OK.', [['role' => 'user', 'text' => 'Ping']], $timeout);
                $outcome = 'answered';
            } catch (LanguageModelUnavailable|LanguageModelRefused $e) {
                $outcome = $e->getMessage();
            }

            $results[$this->label($model)] = sprintf('%s (%.1f s)', $outcome, microtime(true) - $started);
        }

        return $results;
    }

    /**
     * Text models this key can ask, newest names first: candidates for the
     * backup list. Speech, image and embedding models are left out.
     *
     * @return list<string>
     *
     * @throws LanguageModelUnavailable
     */
    abstract public function availableModels(): array;

    /** A time-out moves on to the next model; a failed connection is worth one more try. */
    protected function connectionFailed(ConnectionException $e, int $timeout): LanguageModelBusy
    {
        $timedOut = str_contains(strtolower($e->getMessage()), 'timed out');

        return new LanguageModelBusy(
            $timedOut ? "timed out after {$timeout} s" : 'could not connect',
            retrySameModel: ! $timedOut,
            previous: $e,
        );
    }

    /**
     * An error status another model may not have: not found/retired, too large
     * for this model's limits, rate limited, overloaded.
     *
     * @param  list<int>  $busyStatuses
     */
    protected function failedStatus(int $status, string $message, array $busyStatuses): LanguageModelUnavailable
    {
        return in_array($status, $busyStatuses, true)
            ? new LanguageModelBusy($message, transient: $status !== 404, retrySameModel: $status === 503, overloaded: $status === 503)
            : new LanguageModelUnavailable($message);
    }

    private function note(string $model, string $outcome, float $started): void
    {
        $this->attempts[] = sprintf('%s: %s (%.1f s)', $this->label($model), $outcome, microtime(true) - $started);
    }
}
