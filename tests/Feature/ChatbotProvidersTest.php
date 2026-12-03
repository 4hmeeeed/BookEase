<?php

namespace Tests\Feature;

use App\Chatbot\GroqClient;
use App\Models\ChatInquiry;
use App\Models\Cottage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Groq answers first; Gemini takes over when Groq is rate-limited, overloaded
 * or misconfigured. Both get the same resort data and the same guardrails.
 */
class ChatbotProvidersTest extends TestCase
{
    use RefreshDatabase;

    private const GROQ = 'https://api.groq.com/openai/v1/chat/completions';

    private const GEMINI = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-test-flash:generateContent';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        $this->travelTo('2026-11-04 09:00:00');
        config([
            'bookease.chatbot.enabled' => true,
            'bookease.chatbot.providers' => ['groq', 'gemini'],
            'bookease.contact' => ['phone' => '09171234567', 'email' => null, 'facebook' => null],
            'services.groq.api_key' => 'test-groq-key',
            'services.groq.model' => 'openai/gpt-oss-120b',
            'services.groq.fallback_models' => ['openai/gpt-oss-20b'],
            'services.groq.reasoning_effort' => 'low',
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-test-flash',
            'services.gemini.fallback_models' => [],
            'services.gemini.thinking' => '',
        ]);
        Cottage::factory()->create(['name' => 'Seaside Cottage', 'capacity' => 6, 'price_per_night' => '2500.00']);
    }

    /** @return array<string, mixed> */
    private static function groqAnswer(string $text, string $finish = 'stop'): array
    {
        return ['choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => $text], 'finish_reason' => $finish]]];
    }

    /** @return array<string, mixed> */
    private static function geminiAnswer(string $text): array
    {
        return ['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => $text]]], 'finishReason' => 'STOP']]];
    }

    private function ask(string $question): TestResponse
    {
        return $this->postJson('/ask', ['question' => $question]);
    }

    private function sentTo(string $url, ?string $model = null): int
    {
        return Http::recorded(fn (Request $r) => $r->url() === $url && ($model === null || $r['model'] === $model))->count();
    }

    public function test_groq_answers_first_from_the_resort_data(): void
    {
        Http::fake([
            self::GROQ => Http::response(self::groqAnswer('Seaside Cottage is PHP 2,500.00 per night.')),
            self::GEMINI => Http::response(self::geminiAnswer('Gemini.')),
        ]);

        $this->ask('How much is Seaside Cottage?')
            ->assertExactJson(['answer' => 'Seaside Cottage is PHP 2,500.00 per night.', 'fallback' => false]);

        Http::assertSent(function (Request $r) {
            $messages = $r['messages'];

            return $r->url() === self::GROQ
                && $r->hasHeader('Authorization', 'Bearer test-groq-key')
                && ! str_contains($r->url(), 'test-groq-key')
                && $r['model'] === 'openai/gpt-oss-120b'
                && $messages[0]['role'] === 'system'
                && str_contains($messages[0]['content'], 'Seaside Cottage (')
                && end($messages)['role'] === 'user'
                && str_contains(end($messages)['content'], '<guest_message>')
                && $r['temperature'] === 0.2
                && $r['max_completion_tokens'] > 0
                && $r['reasoning_effort'] === 'low'
                && $r['include_reasoning'] === false;
        });
        $this->assertSame(0, $this->sentTo(self::GEMINI));

        $log = ChatInquiry::sole();
        $this->assertSame('Groq openai/gpt-oss-120b', $log->answered_by);
        $this->assertNull($log->failure_reason);
    }

    public function test_earlier_answers_go_back_to_groq_as_the_assistant(): void
    {
        Http::fake([self::GROQ => Http::response(self::groqAnswer('Rates start at PHP 2,500.00.'))]);

        app(GroqClient::class)->generate('Answer briefly.', [
            ['role' => 'user', 'text' => 'Hi'],
            ['role' => 'model', 'text' => 'Hello! How can I help?'],
            ['role' => 'user', 'text' => 'Rates?'],
        ]);

        Http::assertSent(fn (Request $r) => array_column($r['messages'], 'role') === ['system', 'user', 'assistant', 'user']);
    }

    public function test_a_groq_rate_limit_hands_the_question_to_gemini(): void
    {
        Http::fake([
            self::GROQ => Http::response(['error' => ['message' => 'Rate limit reached for model on tokens per minute (TPM): Limit 8000', 'type' => 'tokens', 'code' => 'rate_limit_exceeded']], 429),
            self::GEMINI => Http::response(self::geminiAnswer('Check-in is at 10:00 AM.')),
        ]);

        $this->ask('What time is check-in?')->assertExactJson(['answer' => 'Check-in is at 10:00 AM.', 'fallback' => false]);

        $log = ChatInquiry::sole();
        $this->assertSame('gemini-test-flash', $log->answered_by);
        $this->assertStringContainsString('Groq openai/gpt-oss-120b: HTTP 429 RATE_LIMIT_EXCEEDED', $log->failure_reason);
        $this->assertStringContainsString('Groq openai/gpt-oss-20b: HTTP 429 RATE_LIMIT_EXCEEDED', $log->failure_reason);
        $this->assertStringContainsString('gemini-test-flash: answered', $log->failure_reason);
        $this->assertStringNotContainsString('Limit 8000', $log->failure_reason, 'Groq\'s message text is not kept');
    }

    public function test_a_bad_groq_key_still_lets_gemini_answer(): void
    {
        Http::fake([
            self::GROQ => Http::response(['error' => ['message' => 'Invalid API Key', 'type' => 'invalid_request_error', 'code' => 'invalid_api_key']], 401),
            self::GEMINI => Http::response(self::geminiAnswer('Hello! How can I help?')),
        ]);

        $this->ask('hi')->assertJson(['answer' => 'Hello! How can I help?', 'fallback' => false]);

        $this->assertSame(1, $this->sentTo(self::GROQ), 'the other Groq model uses the same key, so it is skipped');
        $this->assertStringContainsString('HTTP 401 INVALID_API_KEY', ChatInquiry::sole()->failure_reason);
    }

    public function test_a_groq_safety_refusal_is_not_passed_on_to_gemini(): void
    {
        Http::fake([
            self::GROQ => Http::response(self::groqAnswer('', 'content_filter')),
            self::GEMINI => Http::response(self::geminiAnswer('Gemini.')),
        ]);

        $this->ask('Tell me something awful.')->assertJson(['fallback' => true])
            ->assertJsonPath('answer', fn (string $a) => str_contains($a, 'I can answer questions about Labnasan Resort'));

        $this->assertSame(0, $this->sentTo(self::GEMINI));
    }

    public function test_an_empty_groq_answer_moves_on_to_the_next_model(): void
    {
        Http::fake([
            self::GROQ => fn (Request $r) => $r['model'] === 'openai/gpt-oss-120b'
                ? Http::response(self::groqAnswer('', 'length'))
                : Http::response(self::groqAnswer('Hello from the smaller model.')),
        ]);

        $this->ask('hi')->assertJson(['answer' => 'Hello from the smaller model.']);

        $this->assertStringContainsString('Groq openai/gpt-oss-120b: empty answer (length)', ChatInquiry::sole()->failure_reason);
        $this->assertSame('Groq openai/gpt-oss-20b', ChatInquiry::sole()->answered_by);
    }

    public function test_without_a_groq_key_only_gemini_is_asked(): void
    {
        config(['services.groq.api_key' => null]);
        Http::fake([self::GEMINI => Http::response(self::geminiAnswer('Hello!'))]);

        $this->ask('hi')->assertJson(['answer' => 'Hello!']);

        $this->assertSame(0, $this->sentTo(self::GROQ));
        $this->assertSame('gemini-test-flash', ChatInquiry::sole()->answered_by);
    }

    public function test_the_provider_order_is_a_setting(): void
    {
        config(['bookease.chatbot.providers' => ['gemini', 'groq']]);
        Http::fake([
            self::GROQ => Http::response(self::groqAnswer('Groq.')),
            self::GEMINI => Http::response(self::geminiAnswer('Gemini.')),
        ]);

        $this->ask('hi')->assertJson(['answer' => 'Gemini.']);

        $this->assertSame(0, $this->sentTo(self::GROQ));
    }

    public function test_when_every_provider_is_busy_the_guest_is_asked_to_try_again(): void
    {
        Http::fake([
            self::GROQ => Http::response(['error' => ['type' => 'internal_server_error', 'code' => 'service_unavailable']], 503),
            self::GEMINI => Http::response(['error' => ['status' => 'UNAVAILABLE']], 503),
        ]);

        $this->ask('hi')->assertJson(['fallback' => true])
            ->assertJsonPath('answer', fn (string $a) => str_contains($a, 'busy right now'));

        $reason = ChatInquiry::sole()->failure_reason;
        $this->assertStringContainsString('Groq openai/gpt-oss-120b: HTTP 503', $reason);
        $this->assertStringContainsString('gemini-test-flash: HTTP 503 UNAVAILABLE', $reason);
        $this->assertSame('Overloaded', ChatInquiry::sole()->failureTag());
        $this->assertSame(2, $this->sentTo(self::GROQ), 'Gemini follows, so the last Groq model is not retried when overloaded');
        $this->assertSame(2, $this->sentTo(self::GEMINI), 'nothing follows Gemini, so its overloaded model gets one retry');
    }

    public function test_the_providers_share_one_time_budget(): void
    {
        config(['bookease.chatbot.total_timeout' => 3]);
        Http::fake([
            self::GROQ => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429),
            self::GEMINI => Http::response(self::geminiAnswer('Gemini.')),
        ]);

        $this->ask('hi')->assertJson(['fallback' => true]);

        $this->assertSame(1, $this->sentTo(self::GROQ));
        $this->assertSame(0, $this->sentTo(self::GEMINI), 'no provider starts with under 3 s left');
    }

    public function test_without_any_key_the_owner_sees_it_is_not_set_up(): void
    {
        config(['services.groq.api_key' => null, 'services.gemini.api_key' => null]);
        Http::fake();

        $this->ask('hi')->assertJson(['fallback' => true]);

        $log = ChatInquiry::sole();
        $this->assertSame('No chatbot API key is configured (GROQ_API_KEY or GEMINI_API_KEY).', $log->failure_reason);
        $this->assertSame('Not set up', $log->failureTag());
        Http::assertNothingSent();
    }

    public function test_a_markdown_table_in_an_answer_is_flattened(): void
    {
        Http::fake([self::GROQ => Http::response(self::groqAnswer("Our rates:\n\n| Unit | Rate |\n|---|---|\n| Seaside Cottage | PHP 2,500.00 per night |"))]);

        $answer = $this->ask('Rates?')->json('answer');

        $this->assertStringNotContainsString('|', $answer);
        $this->assertStringNotContainsString('---', $answer);
        $this->assertStringContainsString('Seaside Cottage: PHP 2,500.00 per night', $answer);
    }
}
