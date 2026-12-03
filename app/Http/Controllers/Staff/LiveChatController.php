<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\LiveChatReplyRequest;
use App\Services\LiveChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Contingency live chat for the owner and staff: see who is chatting with the
 * assistant now, take a conversation over, reply in person, hand it back.
 */
class LiveChatController extends Controller
{
    public function __construct(private readonly LiveChatService $live) {}

    public function index(Request $request): View
    {
        return view('staff.chats.index', [
            'chats' => $this->live->liveChats($request->user()),
            'liveMinutes' => LiveChatService::LIVE_MINUTES,
        ]);
    }

    public function show(Request $request, string $conversation): View
    {
        $this->ensureChat($conversation);

        return view('staff.chats.show', [
            'chat' => $conversation,
            'items' => $this->live->timeline($conversation),
            'live' => $this->live->deskLive($conversation, $request->user()),
            'lapseMinutes' => LiveChatService::LAPSE_MINUTES,
        ]);
    }

    public function feed(Request $request, string $conversation): JsonResponse
    {
        $this->ensureChat($conversation);

        return response()->json([
            'items' => $this->live->timeline($conversation, max(0, (int) $request->query('after_message')), max(0, (int) $request->query('after_reply'))),
            'live' => $this->live->deskLive($conversation, $request->user()),
        ]);
    }

    public function takeOver(Request $request, string $conversation): JsonResponse
    {
        $this->ensureChat($conversation);
        $this->live->takeOver($conversation, $request->user());

        return response()->json(['live' => $this->live->deskLive($conversation, $request->user())]);
    }

    public function reply(LiveChatReplyRequest $request, string $conversation): JsonResponse
    {
        $this->ensureChat($conversation);
        $reply = $this->live->reply($conversation, $request->user(), $request->validated('body'));

        return response()->json([
            'item' => [
                'kind' => 'staff', 'key' => "s{$reply->id}", 'id' => $reply->id, 'text' => $reply->body,
                'from' => LiveChatService::roleLabel($request->user()).' · '.$request->user()->name,
                'at' => $reply->created_at->toIso8601String(),
            ],
            'live' => $this->live->deskLive($conversation, $request->user()),
        ]);
    }

    public function release(Request $request, string $conversation): JsonResponse
    {
        $this->ensureChat($conversation);
        $this->live->release($conversation);

        return response()->json(['live' => null]);
    }

    private function ensureChat(string $chat): void
    {
        abort_unless($this->live->exists($chat), 404);
    }
}
