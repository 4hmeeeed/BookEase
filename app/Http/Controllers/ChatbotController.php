<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChatbotQuestionRequest;
use App\Services\ChatbotService;
use App\Services\LiveChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ChatbotController extends Controller
{
    public function __invoke(ChatbotQuestionRequest $request, ChatbotService $chatbot, LiveChatService $live): JsonResponse
    {
        // A random chat id groups a visitor's questions. The Laravel session id
        // itself is never logged, since it would let anyone reading logs hijack a session.
        $chatId = $request->session()->get('chatbot_id');

        if (! is_string($chatId) || ! Str::isUuid($chatId)) {
            $chatId = (string) Str::uuid();
            $request->session()->put('chatbot_id', $chatId);
        }

        // The owner or staff took over this chat: the message goes to them, not the bot.
        if ($with = $live->guestLive($chatId)) {
            $live->guestMessage($chatId, $request->user(), $request->validated('question'));

            return response()->json(['answer' => null, 'fallback' => false, 'live' => $with]);
        }

        $reply = $chatbot->ask($request->validated('question'), $request->user(), $chatId);

        return response()->json([
            'answer' => $reply->answer,
            'fallback' => $reply->fallback,
        ]);
    }

    /** The chat window's check for staff replies; only ever this browser's own chat. */
    public function updates(Request $request, LiveChatService $live): JsonResponse
    {
        $chatId = $request->session()->get('chatbot_id');

        return response()->json($live->forGuest(is_string($chatId) ? $chatId : null, max(0, (int) $request->query('after', 0))));
    }
}
