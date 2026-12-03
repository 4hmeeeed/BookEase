<?php

namespace Tests\Feature;

use App\Models\Cottage;
use App\Models\ResortPolicy;
use App\Models\User;
use App\Services\ChatbotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * House rules the owner types in (extra-person fee, pets, outside food).
 * The chatbot quotes only what is entered here, never a rule it was not given.
 */
class ResortPolicyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-03 09:00:00');
        $this->admin = User::factory()->admin()->create();
        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-test-flash',
            'bookease.chatbot.enabled' => true,
        ]);
        Cottage::factory()->create(['name' => 'Seaside Cottage', 'price_per_night' => '2500.00']);
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Extra person',
            'body' => '₱100 per head, per night, above the unit\'s capacity.',
            'sort_order' => 1,
            'is_active' => '1',
        ], $overrides);
    }

    public function test_only_the_owner_can_manage_policies(): void
    {
        $policy = ResortPolicy::create($this->payload());

        foreach ([User::factory()->create(), User::factory()->staff()->create()] as $user) {
            $this->actingAs($user)->get('/admin/policies')->assertForbidden();
            $this->actingAs($user)->get('/admin/policies/create')->assertForbidden();
            $this->actingAs($user)->post('/admin/policies', $this->payload(['title' => 'Sneaky']))->assertForbidden();
            $this->actingAs($user)->put("/admin/policies/{$policy->id}", $this->payload(['title' => 'Changed']))->assertForbidden();
            $this->actingAs($user)->delete("/admin/policies/{$policy->id}")->assertForbidden();
        }

        $this->assertDatabaseCount('resort_policies', 1);
        $this->assertSame('Extra person', $policy->fresh()->title);

        $this->app['auth']->forgetGuards();
        $this->get('/admin/policies')->assertRedirect('/staff/login');
    }

    public function test_owner_adds_edits_hides_and_deletes_a_policy(): void
    {
        $this->actingAs($this->admin)->get('/admin/policies')->assertOk()->assertSee('House rules');
        $this->actingAs($this->admin)->get('/admin/policies/create')->assertOk();

        $this->actingAs($this->admin)->post('/admin/policies', $this->payload())
            ->assertRedirect('/admin/policies');
        $policy = ResortPolicy::sole();
        $this->assertTrue($policy->is_active);

        $this->actingAs($this->admin)->get("/admin/policies/{$policy->id}/edit")->assertOk()->assertSee('₱100 per head');
        $this->actingAs($this->admin)->get('/admin/policies')->assertOk()->assertSee('Extra person');

        $this->actingAs($this->admin)->put("/admin/policies/{$policy->id}", $this->payload(['body' => 'PHP 150 per head.', 'is_active' => '0']))
            ->assertRedirect('/admin/policies');
        $this->assertSame('PHP 150 per head.', $policy->fresh()->body);
        $this->assertFalse($policy->fresh()->is_active);

        $this->actingAs($this->admin)->delete("/admin/policies/{$policy->id}")->assertRedirect('/admin/policies');
        $this->assertDatabaseCount('resort_policies', 0);
    }

    public function test_policy_text_is_stored_as_plain_text_within_limits(): void
    {
        $this->actingAs($this->admin)->post('/admin/policies', $this->payload([
            'title' => '  <b>Pets</b>  ',
            'body' => "Small pets are welcome <script>alert(1)</script>on a leash.",
        ]))->assertSessionHasNoErrors();

        $policy = ResortPolicy::sole();
        $this->assertSame('Pets', $policy->title);
        $this->assertSame('Small pets are welcome alert(1)on a leash.', $policy->body);

        $this->actingAs($this->admin)->post('/admin/policies', $this->payload([
            'title' => str_repeat('a', 121),
            'body' => str_repeat('b', 501),
            'sort_order' => -1,
        ]))->assertSessionHasErrors(['title', 'body', 'sort_order']);

        $this->actingAs($this->admin)->post('/admin/policies', $this->payload(['title' => '<i></i>', 'body' => '   ']))
            ->assertSessionHasErrors(['title', 'body']);

        $this->assertDatabaseCount('resort_policies', 1);
    }

    public function test_only_active_policies_reach_the_chatbot_in_order(): void
    {
        ResortPolicy::create($this->payload(['title' => 'Outside food', 'body' => 'Allowed; no cooking inside the rooms.', 'sort_order' => 2]));
        ResortPolicy::create($this->payload(['sort_order' => 1]));
        ResortPolicy::create($this->payload(['title' => 'Old pet rule', 'body' => 'No pets.', 'is_active' => false]));

        $context = app(ChatbotService::class)->buildContext();

        $this->assertStringContainsString(
            "- Extra person: ₱100 per head, per night, above the unit's capacity.\n- Outside food: Allowed; no cooking inside the rooms.",
            $context,
        );
        $this->assertStringNotContainsString('Old pet rule', $context);
        $this->assertStringNotContainsString('No pets.', $context);
    }

    public function test_saving_or_deleting_a_policy_refreshes_the_chatbot_context(): void
    {
        $chatbot = app(ChatbotService::class);
        $this->assertStringNotContainsString('Extra person', $chatbot->buildContext());

        $this->actingAs($this->admin)->post('/admin/policies', $this->payload());
        $this->assertStringContainsString('Extra person', $chatbot->buildContext());

        $this->actingAs($this->admin)->put('/admin/policies/'.ResortPolicy::sole()->id, $this->payload(['body' => 'PHP 150 per head.']));
        $this->assertStringContainsString('PHP 150 per head.', $chatbot->buildContext());

        $this->actingAs($this->admin)->delete('/admin/policies/'.ResortPolicy::sole()->id);
        $this->assertStringNotContainsString('Extra person', $chatbot->buildContext());
    }

    public function test_chatbot_may_quote_a_fee_the_owner_entered(): void
    {
        ResortPolicy::create($this->payload());
        $answer = 'Each extra person is ₱100 per night.';
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => $answer]]], 'finishReason' => 'STOP']],
        ])]);

        $this->postJson('/ask', ['question' => 'How much for an extra person?'])
            ->assertExactJson(['answer' => $answer, 'fallback' => false]);
    }

    public function test_chatbot_cannot_quote_a_fee_that_was_not_entered(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Each extra person is ₱100 per night.']]], 'finishReason' => 'STOP']],
        ])]);

        $this->postJson('/ask', ['question' => 'How much for an extra person?'])
            ->assertJson(['fallback' => true]);
    }

    public function test_console_links_the_owner_to_house_rules(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee(route('admin.policies.index'));
    }
}
