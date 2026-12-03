<?php

namespace App\Chatbot;

/**
 * The providers the assistant asks, in order (CHATBOT_PROVIDERS, e.g. Groq
 * then Gemini). A provider without a key is skipped. When one is rate-limited,
 * overloaded or misconfigured, the next one gets the question, all within one
 * time budget so the free host never cuts the request off. A safety refusal
 * is final: it isn't passed on to another provider.
 */
class LanguageModelChain implements LanguageModel
{
    /** @var list<string> */
    private array $attempts = [];

    private ?string $answeredBy = null;

    /**
     * @param  list<ModelClient>  $clients  in the order they are asked
     * @param  int  $totalTimeout  seconds for every provider together
     */
    public function __construct(
        private readonly array $clients,
        private readonly int $totalTimeout = 40,
    ) {}

    /** @return list<ModelClient> every provider in order, with or without a key */
    public function clients(): array
    {
        return $this->clients;
    }

    public function generate(string $systemInstruction, array $turns): string
    {
        $this->attempts = [];
        $this->answeredBy = null;

        $clients = array_values(array_filter($this->clients, fn (ModelClient $client) => $client->isConfigured()));

        if ($clients === []) {
            $names = collect($this->clients)->map(fn (ModelClient $client) => $client->keySetting())->join(' or ') ?: 'GROQ_API_KEY';

            throw new LanguageModelUnavailable("No chatbot API key is configured ({$names}).");
        }

        $deadline = microtime(true) + $this->totalTimeout;
        $busy = null;
        $failed = null;

        foreach ($clients as $i => $client) {
            if ($i > 0 && $deadline - microtime(true) < ModelClient::MIN_ATTEMPT_SECONDS) {
                break;
            }

            try {
                $text = $client->generate($systemInstruction, $turns, $deadline, moreAfter: isset($clients[$i + 1]));
                $this->answeredBy = $client->answeredBy();

                return $text;
            } catch (LanguageModelBusy $e) {
                // "Try again in a minute" fits the guest best if any provider was only busy.
                $busy = $busy !== null && $busy->transient ? $busy : $e;
            } catch (LanguageModelUnavailable $e) {
                $failed = $e;
            } finally {
                array_push($this->attempts, ...$client->lastAttempts());
            }
        }

        throw ($busy?->transient ? $busy : null) ?? $failed ?? $busy;
    }

    public function lastAttempts(): array
    {
        return $this->attempts;
    }

    public function answeredBy(): ?string
    {
        return $this->answeredBy;
    }
}
