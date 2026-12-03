<?php

namespace App\Chatbot;

use Throwable;

/**
 * The model is overloaded, rate-limited, timing out, or retired; a different
 * model might still answer.
 *
 * $transient: worth asking the guest to try again in a minute (not a retired model).
 * $retrySameModel: a blip the same model may get past (a failed connection, a 503).
 * $overloaded: Google turned the request away (503). Another model is the better
 * bet then, so the same model is retried only when no other is left.
 */
class LanguageModelBusy extends LanguageModelUnavailable
{
    public function __construct(
        string $message = '',
        public readonly bool $transient = true,
        public readonly bool $retrySameModel = false,
        public readonly bool $overloaded = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
