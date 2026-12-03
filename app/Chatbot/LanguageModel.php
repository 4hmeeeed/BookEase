<?php

namespace App\Chatbot;

/**
 * Something that drafts the assistant's answer from the system instruction
 * (rules + resort data) and the chat so far. Text only: no tools.
 */
interface LanguageModel
{
    /**
     * @param  list<array{role: 'user'|'model', text: string}>  $turns
     *
     * @throws LanguageModelUnavailable
     * @throws LanguageModelRefused
     */
    public function generate(string $systemInstruction, array $turns): string;

    /**
     * What happened on the last generate() call, one line per attempt, e.g.
     * "gemini-x: HTTP 429 RESOURCE_EXHAUSTED (0.6 s)". No keys or response text.
     *
     * @return list<string>
     */
    public function lastAttempts(): array;

    /** The model that gave the last answer, if any. */
    public function answeredBy(): ?string;
}
