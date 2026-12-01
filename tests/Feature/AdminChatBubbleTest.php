<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The owner can chat with the assistant from any page through the floating
 * bubble. Their questions go to the admin test endpoint, so they are logged as
 * admin tests and never count as guest traffic.
 */
class AdminChatBubbleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['bookease.chatbot.enabled' => true]);
    }

    /** A route URL as @js() writes it into the page (slashes escaped). */
    private function js(string $route): string
    {
        return str_replace('/', '\/', route($route));
    }

    public function test_the_owner_gets_the_chat_bubble_on_console_pages(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin')
            ->assertOk()
            ->assertSee('id="chatbot-panel"', false)
            ->assertSee($this->js('admin.chatbot.try'), false)
            ->assertSee('Logged as an admin test');
    }

    public function test_the_owner_chats_as_admin_on_the_public_pages_too(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/cottages')
            ->assertOk()
            ->assertSee($this->js('admin.chatbot.try'), false)
            ->assertDontSee($this->js('chatbot.ask'), false);
    }

    public function test_the_log_page_keeps_only_its_own_test_panel(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/inquiries')
            ->assertOk()
            ->assertSee('Test the assistant')
            ->assertDontSee('id="chatbot-panel"', false);
    }

    public function test_staff_do_not_get_the_bubble_in_the_console(): void
    {
        $this->actingAs(User::factory()->staff()->create())
            ->get('/staff')
            ->assertOk()
            ->assertDontSee('id="chatbot-panel"', false);
    }

    public function test_visitors_still_use_the_guest_endpoint(): void
    {
        $this->get('/cottages')
            ->assertOk()
            ->assertSee($this->js('chatbot.ask'), false)
            ->assertDontSee($this->js('admin.chatbot.try'), false)
            ->assertDontSee('Logged as an admin test');
    }
}
