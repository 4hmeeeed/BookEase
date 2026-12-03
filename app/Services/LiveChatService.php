<?php

namespace App\Services;

use App\Chatbot\Guardrails;
use App\Models\ChatHandover;
use App\Models\ChatInquiry;
use App\Models\ChatStaffReply;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Contingency live chat. The owner or a staff member takes over a guest's
 * chatbot conversation (identified by its random chat id, never the Laravel
 * session id). While they hold it the bot stays quiet; if they hand back, or
 * say nothing for LAPSE_MINUTES, the bot answers again, so no guest is left
 * waiting on an empty desk.
 */
class LiveChatService
{
    /** Staff silence after which the bot answers again. */
    public const LAPSE_MINUTES = 15;

    /** How long after a guest's last message a chat is listed as live. */
    public const LIVE_MINUTES = 30;

    public function __construct(private readonly Guardrails $guardrails) {}

    public function activeHandover(string $chatId): ?ChatHandover
    {
        return ChatHandover::query()
            ->with('starter:id,name,role')
            ->where('session_id', $chatId)
            ->whereNull('ended_at')
            ->where('last_staff_at', '>=', now()->subMinutes(self::LAPSE_MINUTES))
            ->latest('id')
            ->first();
    }

    /** A real guest chat with this id exists (owner test chats don't count). */
    public function exists(string $chatId): bool
    {
        return Str::isUuid($chatId)
            && ChatInquiry::fromGuests()->where('session_id', $chatId)->exists();
    }

    /** Start answering in person, or keep holding a chat someone already took over. */
    public function takeOver(string $chatId, User $staff): ChatHandover
    {
        return DB::transaction(function () use ($chatId, $staff) {
            $open = ChatHandover::query()->where('session_id', $chatId)->whereNull('ended_at')->lockForUpdate()->latest('id')->first();

            if ($open && $open->last_staff_at->gte(now()->subMinutes(self::LAPSE_MINUTES))) {
                $open->forceFill(['last_staff_at' => now()])->save();

                return $open->load('starter:id,name,role');
            }

            // A lapsed handover is closed as of when staff last spoke.
            $open?->forceFill(['ended_at' => $open->last_staff_at])->save();

            return ChatHandover::create([
                'session_id' => $chatId,
                'started_by' => $staff->id,
                'last_staff_at' => now(),
            ])->load('starter:id,name,role');
        });
    }

    public function reply(string $chatId, User $staff, string $body): ChatStaffReply
    {
        $this->takeOver($chatId, $staff);

        return ChatStaffReply::create([
            'session_id' => $chatId,
            'user_id' => $staff->id,
            'body' => $body,
        ])->setRelation('user', $staff);
    }

    /** Hand the chat back to the bot. */
    public function release(string $chatId): void
    {
        ChatHandover::query()->where('session_id', $chatId)->whereNull('ended_at')->update(['ended_at' => now()]);
    }

    /** A guest message while a person holds the chat: logged for staff, no bot answer. */
    public function guestMessage(string $chatId, ?User $guest, string $text): ChatInquiry
    {
        $text = ChatbotService::normalize($text);

        if ($this->guardrails->containsSecret($text)) {
            $text = '[withheld: the message looked like it contained a password, OTP, PIN or card number]';
        }

        return ChatInquiry::create([
            'user_id' => $guest?->id,
            'session_id' => $chatId,
            'question' => $text,
            'context_snapshot' => null,
            'response' => null,
            'was_fallback' => false,
            'for_staff' => true,
        ]);
    }

    // ------------------------------------------------------------------
    // What each side sees
    // ------------------------------------------------------------------

    /**
     * For the guest's chat window: who is answering, and staff replies after $afterId.
     *
     * @return array{live: ?array{with: string}, replies: list<array{id: int, text: string, from: string, at: string}>}
     */
    public function forGuest(?string $chatId, int $afterId = 0): array
    {
        if (! $chatId || ! Str::isUuid($chatId)) {
            return ['live' => null, 'replies' => []];
        }

        $replies = ChatStaffReply::query()
            ->with('user:id,role')
            ->where('session_id', $chatId)
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(50)
            ->get()
            ->map(fn (ChatStaffReply $r) => [
                'id' => $r->id,
                'text' => $r->body,
                'from' => self::roleLabel($r->user),
                'at' => $r->created_at->toIso8601String(),
            ])
            ->all();

        return ['live' => $this->guestLive($chatId), 'replies' => $replies];
    }

    /** @return ?array{with: string} */
    public function guestLive(string $chatId): ?array
    {
        $handover = $this->activeHandover($chatId);

        return $handover ? ['with' => Str::lower(self::roleLabel($handover->starter, withArticle: true))] : null;
    }

    /**
     * For the desk: whether someone holds the chat, and who.
     *
     * @return ?array{by: string, name: ?string, mine: bool}
     */
    public function deskLive(string $chatId, User $viewer): ?array
    {
        $handover = $this->activeHandover($chatId);

        return $handover ? [
            'by' => self::roleLabel($handover->starter),
            'name' => $handover->starter?->name,
            'mine' => $handover->started_by === $viewer->id,
        ] : null;
    }

    /**
     * The conversation for the desk, oldest first, after the given cursors.
     *
     * @return list<array{kind: 'guest'|'bot'|'staff', key: string, text: string, from: ?string, at: string, fallback?: bool}>
     */
    public function timeline(string $chatId, int $afterMessage = 0, int $afterReply = 0): array
    {
        $items = [];

        ChatInquiry::fromGuests()->where('session_id', $chatId)->where('id', '>', $afterMessage)->orderBy('id')
            ->get(['id', 'question', 'response', 'was_fallback', 'for_staff', 'created_at'])
            ->each(function (ChatInquiry $m) use (&$items) {
                $items[] = ['kind' => 'guest', 'key' => "m{$m->id}", 'id' => $m->id, 'text' => $m->question, 'from' => null, 'at' => $m->created_at->toIso8601String(), 'sort' => [$m->created_at->getTimestamp(), 0, $m->id]];

                if (! $m->for_staff && $m->response !== null) {
                    $items[] = ['kind' => 'bot', 'key' => "b{$m->id}", 'id' => $m->id, 'text' => $m->response, 'from' => 'Assistant', 'at' => $m->created_at->toIso8601String(), 'fallback' => $m->was_fallback, 'sort' => [$m->created_at->getTimestamp(), 1, $m->id]];
                }
            });

        ChatStaffReply::with('user:id,name,role')->where('session_id', $chatId)->where('id', '>', $afterReply)->orderBy('id')->get()
            ->each(function (ChatStaffReply $r) use (&$items) {
                $items[] = ['kind' => 'staff', 'key' => "s{$r->id}", 'id' => $r->id, 'text' => $r->body, 'from' => self::roleLabel($r->user).($r->user ? ' · '.$r->user->name : ''), 'at' => $r->created_at->toIso8601String(), 'sort' => [$r->created_at->getTimestamp(), 2, $r->id]];
            });

        usort($items, fn ($a, $b) => $a['sort'] <=> $b['sort']);

        return array_map(function (array $item) {
            unset($item['sort']);

            return $item;
        }, $items);
    }

    /**
     * Guest chats active in the last LIVE_MINUTES, or held by staff, newest first.
     *
     * @return Collection<int, array{id: string, guest: string, last: string, at: \Illuminate\Support\Carbon, live: ?array{by: string, name: ?string, mine: bool}, waiting: bool}>
     */
    public function liveChats(User $viewer): Collection
    {
        $since = now()->subMinutes(self::LIVE_MINUTES);

        $recent = ChatInquiry::fromGuests()->whereNotNull('session_id')->where('created_at', '>=', $since)->distinct()->pluck('session_id');
        $held = ChatHandover::whereNull('ended_at')->where('last_staff_at', '>=', now()->subMinutes(self::LAPSE_MINUTES))->pluck('session_id');

        return $recent->merge($held)->unique()->values()
            ->map(function (string $chatId) use ($viewer) {
                $last = ChatInquiry::fromGuests()->with('user:id,name')->where('session_id', $chatId)->latest('id')->first();

                if (! $last) {
                    return null;
                }

                $lastReplyAt = ChatStaffReply::where('session_id', $chatId)->max('created_at');

                return [
                    'id' => $chatId,
                    'guest' => $last->user?->name ?? 'Visitor '.Str::upper(Str::substr($chatId, 0, 4)),
                    'last' => $last->question,
                    'at' => $last->created_at,
                    'live' => $this->deskLive($chatId, $viewer),
                    // A guest message to staff that no one has answered yet.
                    'waiting' => $last->for_staff && (! $lastReplyAt || $last->created_at->gt($lastReplyAt)),
                ];
            })
            ->filter()
            ->sortByDesc('at')
            ->values();
    }

    /** Badge count for the console: chats with a guest active in the last 10 minutes. */
    public function activeCount(): int
    {
        return ChatInquiry::fromGuests()->whereNotNull('session_id')
            ->where('created_at', '>=', now()->subMinutes(10))
            ->distinct()
            ->count('session_id');
    }

    /** "Owner" or "Resort staff" (with $withArticle: "the owner", "resort staff"). */
    public static function roleLabel(?User $user, bool $withArticle = false): string
    {
        if ($user?->isAdmin()) {
            return $withArticle ? 'the owner' : 'Owner';
        }

        return 'Resort staff';
    }
}
