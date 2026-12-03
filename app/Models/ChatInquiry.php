<?php

namespace App\Models;

use Database\Factories\ChatInquiryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One chatbot exchange: question, the resort data supplied to the model, and the answer.
 * Written only by ChatbotService; never edited afterwards.
 */
class ChatInquiry extends Model
{
    /** @use HasFactory<ChatInquiryFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'was_fallback' => 'boolean',
            'is_admin_test' => 'boolean',
            'for_staff' => 'boolean',
            'response_ms' => 'integer',
        ];
    }

    /**
     * failure_reason holds why the answer fell back or, for an answer that
     * needed a backup model, the tries before it ("model: outcome (s)").
     *
     * @return list<string>
     */
    public function attempts(): array
    {
        return $this->failure_reason ? explode('; ', $this->failure_reason) : [];
    }

    /**
     * A short label for why the answer fell back, from failure_reason:
     * what the owner needs to know at a glance in the log.
     */
    public function failureTag(): ?string
    {
        $reason = (string) $this->failure_reason;

        if (! $this->was_fallback || $reason === '') {
            return null;
        }

        // The last attempt decides: that is the failure the guest saw.
        $last = str_contains($reason, '; ') ? substr($reason, strrpos($reason, '; ') + 2) : $reason;

        return match (true) {
            str_contains($last, 'HTTP 429') => 'Rate-limited',
            str_contains($last, 'timed out') => 'Timed out',
            str_contains($last, 'empty answer') => 'Empty answer',
            str_contains($last, 'could not connect') => 'No connection',
            str_contains($last, 'HTTP 404') => 'Model retired',
            (bool) preg_match('/HTTP (5\d\d|498)/', $last) => 'Overloaded',
            (bool) preg_match('/HTTP 4\d\d/', $last) => 'Request refused',
            str_contains($last, 'blocked') => 'Safety filter',
            str_contains($last, 'switched off'), str_contains($last, 'is configured') => 'Not set up',
            default => 'Guardrail',
        };
    }

    /** Real guest and visitor questions, without the owner's test chats. */
    public function scopeFromGuests(Builder $query): void
    {
        $query->where('is_admin_test', false);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
