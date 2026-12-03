<?php

namespace App\Http\Controllers\Admin;

use App\Chatbot\GeminiClient;
use App\Chatbot\LanguageModelUnavailable;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChatbotQuestionRequest;
use App\Models\ChatInquiry;
use App\Services\ChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Audit log of chatbot exchanges (owner only), plus "Test the assistant":
 * the owner asks the same assistant guests use and sees exactly what they'd get.
 */
class ChatInquiryController extends Controller
{
    private const FILTERS = ['all', 'fallback', 'tests'];

    public function index(Request $request): View
    {
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : 'all';
        $search = trim((string) $request->query('q', ''));
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        $inquiries = ChatInquiry::query()
            ->with('user:id,name,email')
            ->when($filter === 'fallback', fn ($q) => $q->fromGuests()->where('was_fallback', true))
            ->when($filter === 'tests', fn ($q) => $q->where('is_admin_test', true))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('question', 'like', $like)
                ->orWhere('response', 'like', $like)))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $since = now()->subDays(7);
        $week = ChatInquiry::fromGuests()->where('created_at', '>=', $since);

        return view('admin.chatbot.index', [
            'inquiries' => $inquiries,
            'filter' => $filter,
            'search' => $search,
            'stats' => [
                'today' => ChatInquiry::fromGuests()->where('created_at', '>=', today())->count(),
                'week' => (clone $week)->count(),
                'week_fallback' => (clone $week)->where('was_fallback', true)->count(),
                'week_visitors' => (clone $week)->distinct()->count('session_id'),
            ],
        ]);
    }

    public function show(ChatInquiry $inquiry): View
    {
        $inquiry->load('user:id,name,email');

        $conversation = $inquiry->session_id
            ? ChatInquiry::where('session_id', $inquiry->session_id)
                ->whereBetween('created_at', [$inquiry->created_at->copy()->subHours(2), $inquiry->created_at->copy()->addHours(2)])
                ->orderBy('id')
                ->get(['id', 'question', 'response', 'was_fallback', 'created_at'])
            : collect([$inquiry]);

        return view('admin.chatbot.show', compact('inquiry', 'conversation'));
    }

    /** The owner's test question: answered exactly as a guest's would be, logged as a test. */
    public function ask(ChatbotQuestionRequest $request, ChatbotService $chatbot): JsonResponse
    {
        // Separate from the widget's chat id, so test chats never mix with a guest conversation.
        $chatId = $request->session()->get('chatbot_admin_id');

        if (! is_string($chatId) || ! Str::isUuid($chatId)) {
            $chatId = (string) Str::uuid();
            $request->session()->put('chatbot_admin_id', $chatId);
        }

        $reply = $chatbot->ask($request->validated('question'), $request->user(), $chatId, adminTest: true);

        return response()->json([
            'answer' => $reply->answer,
            'fallback' => $reply->fallback,
        ]);
    }

    /**
     * "Check now": does Google answer each configured model right now, and
     * which other text models could stand in when one is overloaded.
     */
    public function checkGemini(GeminiClient $gemini): RedirectResponse
    {
        if (! $gemini->isConfigured()) {
            return redirect()->route('admin.chatbot.index')
                ->with('gemini_check', ['error' => 'No Gemini API key is set (GEMINI_API_KEY in the site settings), so the assistant can’t answer.']);
        }

        $check = ['at' => now()->format('g:i A'), 'models' => $gemini->checkModels()];

        try {
            $check['available'] = $gemini->availableModels();
        } catch (LanguageModelUnavailable $e) {
            $check['list_error'] = $e->getMessage();
        }

        return redirect()->route('admin.chatbot.index')->with('gemini_check', $check);
    }

    /** "Start over" in the test panel: the next question begins a new chat with no history. */
    public function resetTest(Request $request): JsonResponse
    {
        $request->session()->forget('chatbot_admin_id');

        return response()->json(['ok' => true]);
    }
}
