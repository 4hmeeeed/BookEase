<?php

namespace Tests\Feature;

use App\Enums\CottageType;
use App\Models\Cottage;
use App\Models\User;
use App\Services\ChatbotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Each unit lists its amenities. The owner ticks the usual ones in Admin →
 * Cottages and types any others; guests see them on the unit's page and the
 * chatbot answers from them.
 */
class CottageAmenitiesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->admin()->create();
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'White Cottage 1',
            'type' => CottageType::Cottage->value,
            'capacity' => 6,
            'price_per_night' => '1500',
            'description' => 'A white cottage in the row on the left.',
            'is_active' => '1',
        ], $overrides);
    }

    public function test_the_owner_ticks_the_usual_amenities_and_types_others(): void
    {
        $this->actingAs($this->owner)->get('/admin/cottages/create')->assertOk()
            ->assertSee('Amenities')
            ->assertSee('Table and benches')
            ->assertSee('Shared restroom and shower');

        $this->actingAs($this->owner)->post('/admin/cottages', $this->payload([
            'amenities' => ['Lights', 'Table and benches', 'Lights'],
            'other_amenities' => "  Grilling area \n\nHammock, Lights",
        ]))->assertSessionHasNoErrors();

        $cottage = Cottage::sole();
        // the usual ones in the checklist's order, then the owner's own; no blanks or repeats
        $this->assertSame(['Table and benches', 'Lights', 'Grilling area', 'Hammock'], $cottage->amenities);

        $this->actingAs($this->owner)->get("/admin/cottages/{$cottage->id}/edit")->assertOk()
            ->assertSee('value="Lights" checked', false)
            ->assertSee("Grilling area\nHammock", false);

        $this->actingAs($this->owner)->put("/admin/cottages/{$cottage->id}", $this->payload())->assertSessionHasNoErrors();
        $this->assertSame([], $cottage->fresh()->amenities, 'unticking everything clears the list');
    }

    public function test_amenities_are_checked_before_saving(): void
    {
        $this->actingAs($this->owner)->post('/admin/cottages', $this->payload(['other_amenities' => str_repeat('x', 81)]))
            ->assertSessionHasErrors('other_amenities');
        $this->actingAs($this->owner)->post('/admin/cottages', $this->payload(['amenities' => 'Lights']))
            ->assertSessionHasErrors('amenities');

        $this->assertSame(0, Cottage::count());
    }

    public function test_guests_see_a_units_amenities(): void
    {
        $kubo = Cottage::factory()->create(['name' => 'Bahay Kubo 1', 'amenities' => ['Sleeping area on the 2nd floor', 'Electric fan']]);
        $bare = Cottage::factory()->create(['amenities' => null]);

        $this->get("/cottages/{$kubo->id}")->assertOk()
            ->assertSeeInOrder(['Amenities', 'Sleeping area on the 2nd floor', 'Electric fan']);
        $this->get("/cottages/{$bare->id}")->assertOk()->assertDontSee('Amenities');
    }

    public function test_the_chatbot_answers_from_the_amenities(): void
    {
        Cottage::factory()->create(['name' => 'White Cottage 2', 'amenities' => ['Table and benches', 'Electric outlet']]);

        $this->assertStringContainsString(
            'Amenities: Table and benches, Electric outlet.',
            app(ChatbotService::class)->buildContext(),
        );
    }
}
