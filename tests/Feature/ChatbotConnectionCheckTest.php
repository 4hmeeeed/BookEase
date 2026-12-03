<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * "Check now" on the chatbot log: the owner sees whether each provider (Groq,
 * Gemini) answers each configured model right now, and which other text
 * models each key can use, to pick backups when one is overloaded or retired.
 * The keys never leave the server.
 */
class ChatbotConnectionCheckTest extends TestCase
{
    use RefreshDatabase;

    private const GEMINI = 'https://generativelanguage.googleapis.com/v1beta/models';

    private const GROQ = 'https://api.groq.com/openai/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bookease.chatbot.providers' => ['groq', 'gemini'],
            'services.groq.api_key' => null,
            'services.groq.model' => 'openai/gpt-oss-120b',
            'services.groq.fallback_models' => ['openai/gpt-oss-20b'],
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-test-flash',
            'services.gemini.fallback_models' => ['gemini-test-lite'],
        ]);
    }

    private function fakeGoogle(): void
    {
        Http::fake([
            self::GEMINI.'/gemini-test-flash:generateContent' => Http::response(['error' => ['status' => 'UNAVAILABLE']], 503),
            self::GEMINI.'/gemini-test-lite:generateContent' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'OK']]], 'finishReason' => 'STOP']]]),
            self::GEMINI.'*' => Http::response(['models' => [
                ['name' => 'models/gemini-2.5-flash', 'supportedGenerationMethods' => ['generateContent', 'countTokens']],
                ['name' => 'models/gemini-3.1-flash', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemini-embedding-001', 'supportedGenerationMethods' => ['embedContent']],
                ['name' => 'models/gemini-3.1-flash-preview-tts', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemini-3.1-flash-image', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemma-small', 'supportedGenerationMethods' => ['generateContent']],
            ]]),
        ]);
    }

    public function test_the_owner_sees_each_gemini_model_answer_and_the_models_the_key_can_use(): void
    {
        $this->fakeGoogle();
        $owner = User::factory()->admin()->create();

        $this->actingAs($owner)->post('/admin/inquiries/check-connection')
            ->assertRedirect('/admin/inquiries');

        $this->actingAs($owner)->get('/admin/inquiries')->assertOk()
            ->assertSee('No Groq API key is set (GROQ_API_KEY')
            ->assertSeeInOrder(['Checked at', 'gemini-test-flash', 'HTTP 503 UNAVAILABLE', 'gemini-test-lite', 'answered'])
            ->assertSeeInOrder(['gemini-3.1-flash', 'gemini-2.5-flash']) // newest first
            ->assertDontSee('gemini-embedding-001')
            ->assertDontSee('preview-tts')
            ->assertDontSee('gemini-3.1-flash-image')
            ->assertDontSee('gemma-small');

        Http::assertSent(fn (Request $r) => $r->hasHeader('x-goog-api-key', 'test-gemini-key') && ! str_contains($r->url(), 'test-gemini-key'));
        Http::assertNotSent(fn (Request $r) => str_starts_with($r->url(), self::GROQ));
    }

    public function test_groq_is_checked_first_with_its_own_models(): void
    {
        config(['services.groq.api_key' => 'test-groq-key']);
        Http::fake([
            self::GROQ.'/chat/completions' => fn (Request $r) => $r['model'] === 'openai/gpt-oss-120b'
                ? Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'OK'], 'finish_reason' => 'stop']]])
                : Http::response(['error' => ['code' => 'rate_limit_exceeded', 'message' => 'Limit 8000']], 429),
            self::GROQ.'/models' => Http::response(['data' => [
                ['id' => 'openai/gpt-oss-120b', 'active' => true],
                ['id' => 'openai/gpt-oss-20b', 'active' => true],
                ['id' => 'whisper-large-v3', 'active' => true],
                ['id' => 'meta-llama/llama-prompt-guard-2-86m', 'active' => true],
                ['id' => 'old/retired-model', 'active' => false],
            ]]),
            self::GEMINI.'*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'OK']]], 'finishReason' => 'STOP']]]),
        ]);
        $owner = User::factory()->admin()->create();

        $this->actingAs($owner)->post('/admin/inquiries/check-connection');

        $this->actingAs($owner)->get('/admin/inquiries')->assertOk()
            ->assertSeeInOrder(['Groq openai/gpt-oss-120b', 'answered', 'Groq openai/gpt-oss-20b', 'HTTP 429 RATE_LIMIT_EXCEEDED', 'gemini-test-flash'])
            ->assertSee('openai/gpt-oss-120b, openai/gpt-oss-20b') // the models the Groq key can use
            ->assertDontSee('whisper-large-v3')
            ->assertDontSee('prompt-guard')
            ->assertDontSee('old/retired-model')
            ->assertDontSee('Limit 8000');

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), self::GROQ)
            && $r->hasHeader('Authorization', 'Bearer test-groq-key')
            && ! str_contains($r->url(), 'test-groq-key'));
    }

    public function test_the_card_shows_the_order_the_assistant_asks_before_any_check(): void
    {
        config(['services.groq.api_key' => 'test-groq-key']);
        Http::fake();

        $this->actingAs(User::factory()->admin()->create())->get('/admin/inquiries')->assertOk()
            ->assertSee('AI connection')
            ->assertSeeInOrder(['Groq openai/gpt-oss-120b', 'Groq openai/gpt-oss-20b', 'gemini-test-flash', 'gemini-test-lite'])
            ->assertSee('Check now');

        Http::assertNothingSent();
    }

    public function test_a_provider_without_a_key_is_shown_as_skipped(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->admin()->create())->get('/admin/inquiries')->assertOk()
            ->assertSee('Groq has no API key yet (GROQ_API_KEY), so it is skipped.');
    }

    public function test_staff_and_guests_cannot_run_the_check(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->staff()->create())->post('/admin/inquiries/check-connection')->assertForbidden();
        $this->actingAs(User::factory()->create())->post('/admin/inquiries/check-connection')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_without_any_key_nothing_is_sent(): void
    {
        config(['services.gemini.api_key' => null]);
        Http::fake();

        $this->actingAs(User::factory()->admin()->create())->followingRedirects()
            ->post('/admin/inquiries/check-connection')
            ->assertSee('No Groq API key is set')
            ->assertSee('No Gemini API key is set');

        Http::assertNothingSent();
    }
}
