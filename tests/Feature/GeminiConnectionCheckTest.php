<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * "Check now" on the chatbot log: the owner sees whether Google answers each
 * configured model right now, and which other text models the key can use,
 * to pick backup models when one is overloaded. The key never leaves the server.
 */
class GeminiConnectionCheckTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    private const BASE = 'https://generativelanguage.googleapis.com/v1beta/models';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-test-flash',
            'services.gemini.fallback_models' => ['gemini-test-lite'],
        ]);
    }

    private function fakeGoogle(): void
    {
        Http::fake([
            self::BASE.'/gemini-test-flash:generateContent' => Http::response(['error' => ['status' => 'UNAVAILABLE']], 503),
            self::BASE.'/gemini-test-lite:generateContent' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'OK']]], 'finishReason' => 'STOP']]]),
            self::BASE.'*' => Http::response(['models' => [
                ['name' => 'models/gemini-2.5-flash', 'supportedGenerationMethods' => ['generateContent', 'countTokens']],
                ['name' => 'models/gemini-3.1-flash', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemini-embedding-001', 'supportedGenerationMethods' => ['embedContent']],
                ['name' => 'models/gemini-3.1-flash-preview-tts', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemini-3.1-flash-image', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemma-small', 'supportedGenerationMethods' => ['generateContent']],
            ]]),
        ]);
    }

    public function test_the_owner_sees_each_model_answer_and_the_models_the_key_can_use(): void
    {
        $this->fakeGoogle();
        $owner = User::factory()->admin()->create();

        $this->actingAs($owner)->post('/admin/inquiries/check-gemini')
            ->assertRedirect('/admin/inquiries');

        $this->actingAs($owner)->get('/admin/inquiries')->assertOk()
            ->assertSeeInOrder(['gemini-test-flash', 'HTTP 503 UNAVAILABLE', 'gemini-test-lite', 'answered'])
            ->assertSeeInOrder(['gemini-3.1-flash', 'gemini-2.5-flash']) // newest first
            ->assertDontSee('gemini-embedding-001')
            ->assertDontSee('preview-tts')
            ->assertDontSee('gemini-3.1-flash-image')
            ->assertDontSee('gemma-small');

        Http::assertSent(fn (Request $r) => $r->hasHeader('x-goog-api-key', 'test-gemini-key') && ! str_contains($r->url(), 'test-gemini-key'));
    }

    public function test_the_card_shows_the_configured_models_before_any_check(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->admin()->create())->get('/admin/inquiries')->assertOk()
            ->assertSee('Gemini connection')
            ->assertSee('gemini-test-flash')
            ->assertSee('Check now');

        Http::assertNothingSent();
    }

    public function test_staff_and_guests_cannot_run_the_check(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->staff()->create())->post('/admin/inquiries/check-gemini')->assertForbidden();
        $this->actingAs(User::factory()->create())->post('/admin/inquiries/check-gemini')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_without_a_key_nothing_is_sent(): void
    {
        config(['services.gemini.api_key' => null]);
        Http::fake();

        $this->actingAs(User::factory()->admin()->create())->followingRedirects()
            ->post('/admin/inquiries/check-gemini')
            ->assertSee('No Gemini API key is set');

        Http::assertNothingSent();
    }
}
