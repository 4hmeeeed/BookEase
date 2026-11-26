<?php

namespace Tests\Feature;

use App\Models\ChatInquiry;
use App\Models\Cottage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * "Test the assistant" on the owner's audit log: the owner chats with the same
 * assistant guests use; the exchange is logged as an admin test and never
 * counts as guest traffic or a missed question.
 */
class ChatbotAdminTestTest extends TestCase
{
    use RefreshDatabase;

    private const GEMINI = 'generativelanguage.googleapis.com/*';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-01 09:00:00');
        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-test-flash',
            'bookease.chatbot.enabled' => true,
            'bookease.contact' => ['phone' => null, 'email' => null, 'facebook' => null],
        ]);

        Cottage::factory()->create(['name' => 'Seaside Cottage', 'capacity' => 6, 'price_per_night' => '2500.00']);
        $this->owner = User::factory()->admin()->create();
    }

    private function geminiReplies(string $text): void
    {
        Http::fake([self::GEMINI => Http::response([
            'candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => $text]]], 'finishReason' => 'STOP']],
        ])]);
    }

    public function test_the_owner_gets_the_same_answer_and_it_is_logged_as_a_test(): void
    {
        $this->geminiReplies('Seaside Cottage fits up to 6 guests.');

        $this->actingAs($this->owner)
            ->postJson('/admin/inquiries/try', ['question' => 'We are 5, which cottage fits?'])
            ->assertExactJson(['answer' => 'Seaside Cottage fits up to 6 guests.', 'fallback' => false]);

        $row = ChatInquiry::sole();
        $this->assertTrue($row->is_admin_test);
        $this->assertSame($this->owner->id, $row->user_id);
        $this->assertStringContainsString('Seaside Cottage', $row->context_snapshot);
    }

    public function test_guest_questions_are_not_marked_as_tests(): void
    {
        $this->geminiReplies('Check-in is at 2:00 PM.');

        $this->postJson('/ask', ['question' => 'What time is check-in?'])->assertOk();

        $this->assertFalse(ChatInquiry::sole()->is_admin_test);
    }

    public function test_only_the_owner_can_use_the_test_panel(): void
    {
        $this->geminiReplies('never shown');

        $this->postJson('/admin/inquiries/try', ['question' => 'Hello'])->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson('/admin/inquiries/try', ['question' => 'Hello'])->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->postJson('/admin/inquiries/try', ['question' => 'Hello'])->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame(0, ChatInquiry::count());
    }

    public function test_a_test_fallback_does_not_alert_the_owner(): void
    {
        config(['bookease.chatbot.enabled' => false]);

        $this->actingAs($this->owner)->postJson('/admin/inquiries/try', ['question' => 'Do you allow pets?'])
            ->assertJson(['fallback' => true]);

        $this->assertSame(0, $this->owner->notifications()->count());
    }

    public function test_tests_stay_out_of_guest_stats_and_have_their_own_filter(): void
    {
        ChatInquiry::factory()->create(['question' => 'Guest asks about wifi']);
        ChatInquiry::factory()->fallback()->create(['question' => 'Owner tried pets', 'is_admin_test' => true]);

        $this->actingAs($this->owner)->get('/admin/inquiries')
            ->assertOk()
            ->assertSee('Test the assistant')
            ->assertSee('Admin test')
            ->assertViewHas('stats', fn (array $stats) => $stats['today'] === 1 && $stats['week_fallback'] === 0);

        $this->actingAs($this->owner)->get('/admin/inquiries?filter=fallback')->assertDontSee('Owner tried pets');

        $this->actingAs($this->owner)->get('/admin/inquiries?filter=tests')
            ->assertSee('Owner tried pets')->assertDontSee('Guest asks about wifi');
    }

    public function test_start_over_begins_a_new_test_chat(): void
    {
        $this->geminiReplies('Hello!');

        $this->actingAs($this->owner)->postJson('/admin/inquiries/try', ['question' => 'Hi'])->assertOk();
        $this->actingAs($this->owner)->postJson('/admin/inquiries/try/reset')->assertOk();
        $this->actingAs($this->owner)->postJson('/admin/inquiries/try', ['question' => 'Hi again'])->assertOk();

        $this->assertSame(2, ChatInquiry::distinct()->count('session_id'));
    }
}
