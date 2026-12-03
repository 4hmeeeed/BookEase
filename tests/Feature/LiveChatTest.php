<?php

namespace Tests\Feature;

use App\Models\ChatHandover;
use App\Models\ChatInquiry;
use App\Models\ChatStaffReply;
use App\Models\Cottage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Contingency: the owner or a staff member takes over a guest's chat and
 * answers in person. The bot stays quiet meanwhile, the guest sees who they
 * are talking to, and the bot answers again once staff hand back or go quiet.
 */
class LiveChatTest extends TestCase
{
    use RefreshDatabase;

    private const GEMINI = 'generativelanguage.googleapis.com/*';

    private User $owner;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-03 09:00:00');
        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-test-flash',
            'bookease.chatbot.enabled' => true,
        ]);
        Cottage::factory()->create(['name' => 'Seaside Cottage', 'price_per_night' => '2500.00']);
        $this->owner = User::factory()->admin()->create();
        $this->staff = User::factory()->staff()->create();
        $this->geminiReplies('Check-in is at 10:00 AM.');
    }

    private function geminiReplies(string $text): void
    {
        Http::fake([self::GEMINI => Http::response([
            'candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => $text]]], 'finishReason' => 'STOP']],
        ])]);
    }

    private function guestAsks(string $question): TestResponse
    {
        return $this->postJson('/ask', ['question' => $question]);
    }

    /** A visitor starts chatting; returns their chat id. */
    private function startChat(): string
    {
        $this->guestAsks('What time is check-in?')->assertOk();

        return ChatInquiry::latest('id')->value('session_id');
    }

    private function desk(User $as, string $chat, string $action, array $data = []): TestResponse
    {
        $response = $this->actingAs($as)->postJson("/staff/conversations/{$chat}/{$action}", $data);
        $this->app['auth']->forgetGuards();

        return $response;
    }

    public function test_after_staff_take_over_the_guest_talks_to_a_person_not_the_bot(): void
    {
        $chat = $this->startChat();
        $sentBefore = Http::recorded()->count();

        $this->desk($this->staff, $chat, 'take-over')->assertOk()->assertJsonPath('live.by', 'Resort staff');

        $this->guestAsks('Can I bring a birthday cake?')
            ->assertOk()
            ->assertJson(['answer' => null, 'live' => ['with' => 'resort staff']]);

        $this->assertSame($sentBefore, Http::recorded()->count(), 'The bot must not be asked while staff hold the chat.');
        $message = ChatInquiry::latest('id')->first();
        $this->assertTrue($message->for_staff);
        $this->assertSame('Can I bring a birthday cake?', $message->question);
        $this->assertNull($message->response);
        $this->assertNull($message->context_snapshot);
    }

    public function test_guest_sees_staff_replies_and_who_is_answering(): void
    {
        $chat = $this->startChat();

        $this->getJson('/ask/updates')->assertOk()->assertExactJson(['live' => null, 'replies' => []]);

        $this->desk($this->owner, $chat, 'reply', ['body' => 'Yes, cakes are welcome!'])->assertOk();

        $updates = $this->getJson('/ask/updates')->assertOk();
        $updates->assertJsonPath('live.with', 'the owner')
            ->assertJsonPath('replies.0.text', 'Yes, cakes are welcome!')
            ->assertJsonPath('replies.0.from', 'Owner');

        $after = $updates->json('replies.0.id');
        $this->getJson("/ask/updates?after={$after}")->assertJsonPath('replies', []);
    }

    public function test_a_guest_only_ever_sees_their_own_chat(): void
    {
        $chat = $this->startChat();
        $this->desk($this->staff, $chat, 'reply', ['body' => 'Hello from the desk.']);

        // A different browser: new session, no chat id.
        $this->flushSession();
        $this->getJson('/ask/updates')->assertExactJson(['live' => null, 'replies' => []]);
        $this->guestAsks('Hi')->assertJsonMissingPath('live');
    }

    public function test_handing_back_lets_the_bot_answer_again_without_the_staff_turns(): void
    {
        $chat = $this->startChat();
        $this->desk($this->staff, $chat, 'take-over');
        $this->guestAsks('My card number is 4111 1111 1111 1111, can you charge it?');
        $this->guestAsks('Are pets allowed?');
        $this->desk($this->staff, $chat, 'release')->assertOk()->assertJsonPath('live', null);

        $this->getJson('/ask/updates')->assertJsonPath('live', null);
        $this->guestAsks('And what time is check-out?')->assertOk()->assertJsonPath('answer', 'Check-in is at 10:00 AM.');

        // The secret was never kept, and the bot's history skips the staff-only turns.
        $this->assertDatabaseMissing('chat_inquiries', ['question' => 'My card number is 4111 1111 1111 1111, can you charge it?']);
        $sent = json_encode(Http::recorded()->last()[0]->data());
        $this->assertStringNotContainsString('Are pets allowed?', $sent);
        $this->assertStringContainsString('What time is check-in?', $sent);
    }

    public function test_the_bot_answers_again_after_fifteen_quiet_minutes(): void
    {
        $chat = $this->startChat();
        $this->desk($this->staff, $chat, 'take-over');

        $this->travel(14)->minutes();
        $this->guestAsks('Hello?')->assertJsonPath('live.with', 'resort staff');

        $this->travel(2)->minutes();
        $this->guestAsks('Anyone there?')->assertJsonPath('answer', 'Check-in is at 10:00 AM.')->assertJsonMissingPath('live');
    }

    public function test_only_staff_and_the_owner_reach_live_chats(): void
    {
        $chat = $this->startChat();
        $guest = User::factory()->create();

        $this->actingAs($guest)->get('/staff/conversations')->assertForbidden();
        $this->actingAs($guest)->get("/staff/conversations/{$chat}")->assertForbidden();
        $this->actingAs($guest)->postJson("/staff/conversations/{$chat}/reply", ['body' => 'hi'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->get('/staff/conversations')->assertRedirect('/staff/login');

        $this->assertSame(0, ChatStaffReply::count());
        $this->assertSame(0, ChatHandover::count());

        $this->actingAs($this->staff)->get('/staff/conversations')->assertOk();
        $this->actingAs($this->owner)->get("/staff/conversations/{$chat}")->assertOk()->assertSee('What time is check-in?');
        $this->actingAs($this->staff)->get('/staff/conversations/not-a-chat')->assertNotFound();
        $this->actingAs($this->staff)->get('/staff/conversations/'.\Illuminate\Support\Str::uuid())->assertNotFound();
    }

    public function test_live_list_shows_recent_guest_chats_only(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Reyes']);
        $this->actingAs($ana)->postJson('/ask', ['question' => 'Is Dec 24 free?']);
        $this->app['auth']->forgetGuards();
        ChatInquiry::factory()->create(['question' => 'An old question', 'created_at' => now()->subHour()]);
        ChatInquiry::factory()->create(['question' => 'Owner test question', 'is_admin_test' => true]);

        $this->actingAs($this->staff)->get('/staff/conversations')
            ->assertOk()
            ->assertSee('Ana Reyes')
            ->assertSee('Is Dec 24 free?')
            ->assertDontSee('An old question')
            ->assertDontSee('Owner test question');
    }

    public function test_desk_feed_brings_new_guest_messages(): void
    {
        $chat = $this->startChat();
        $this->desk($this->staff, $chat, 'take-over');
        $first = ChatInquiry::max('id');

        $this->guestAsks('Can we arrive at 9?');

        $this->actingAs($this->staff)->getJson("/staff/conversations/{$chat}/feed?after_message={$first}&after_reply=0")
            ->assertOk()
            ->assertJsonPath('items.0.kind', 'guest')
            ->assertJsonPath('items.0.text', 'Can we arrive at 9?')
            ->assertJsonPath('live.by', 'Resort staff');
    }

    public function test_replies_are_plain_text_within_limits(): void
    {
        $chat = $this->startChat();

        $this->desk($this->staff, $chat, 'reply', ['body' => '   '])->assertUnprocessable();
        $this->desk($this->staff, $chat, 'reply', ['body' => str_repeat('a', 1001)])->assertUnprocessable();
        $this->assertSame(0, ChatStaffReply::count());

        $this->desk($this->staff, $chat, 'reply', ['body' => '<b>Hi</b> there'])->assertOk();
        $this->assertSame('<b>Hi</b> there', ChatStaffReply::sole()->body);
        $this->actingAs($this->staff)->get("/staff/conversations/{$chat}")
            ->assertDontSee('<b>Hi</b>', false)
            ->assertSee('&lt;b&gt;Hi&lt;/b&gt; there', false);
    }

    public function test_widget_checks_for_staff_replies_but_the_owner_test_chat_does_not(): void
    {
        // @js() writes the URL with escaped slashes.
        $this->get('/')->assertSee('\/ask\/updates', false);
        $this->actingAs($this->owner)->get('/admin')->assertDontSee('\/ask\/updates', false);
    }

    public function test_console_links_staff_and_owner_to_live_chats(): void
    {
        $this->actingAs($this->staff)->get('/staff')->assertSee(route('staff.chats.index'));
        $this->actingAs($this->owner)->get('/admin')->assertSee(route('staff.chats.index'));
    }

    public function test_owner_log_shows_messages_meant_for_staff(): void
    {
        $chat = $this->startChat();
        $this->desk($this->staff, $chat, 'take-over');
        $this->guestAsks('Can I talk to someone?');

        $this->actingAs($this->owner)->get('/admin/inquiries')->assertOk()->assertSee('Can I talk to someone?')->assertSee('To staff');
        $this->actingAs($this->owner)->get('/admin/inquiries/'.ChatInquiry::latest('id')->value('id'))
            ->assertOk()
            ->assertSee(route('staff.chats.show', $chat));
    }
}
