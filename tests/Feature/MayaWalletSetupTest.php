<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\PaymentProof;
use App\Models\PaymentWallet;
use App\Models\User;
use App\Payments\PaymentGateway;
use App\Services\ChatbotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The owner sets up the resort's Maya wallet in the console. Until then Maya
 * appears nowhere a guest pays (booking page, home page, chatbot, refunds).
 */
class MayaWalletSetupTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $guest;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        Notification::fake();
        config([
            'bookease.payments.driver' => 'none',
            'bookease.payments.online' => false,
            'bookease.payments.wallets.gcash' => ['name' => 'Labnasan Resort', 'number' => '0917 123 4567'],
            'bookease.payments.wallets.maya' => ['name' => null, 'number' => null],
        ]);
        $this->app->forgetInstance(PaymentGateway::class);
        $this->travelTo('2026-11-01 09:00:00');

        $this->owner = User::factory()->admin()->create(['name' => 'Resort Owner']);
        $this->guest = User::factory()->create();
        $this->booking = Booking::factory()->for(Cottage::factory())->for($this->guest)
            ->stay('2026-12-10', '2026-12-12')
            ->create(['total_price' => '4000.00']);
    }

    private function bookingPage(): TestResponse
    {
        return $this->actingAs($this->guest)->get("/my/bookings/{$this->booking->reference_code}");
    }

    /** The owner, with the password freshly confirmed. */
    private function asOwner(): static
    {
        return $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function saveMaya(array $overrides = []): TestResponse
    {
        return $this->asOwner()->from('/admin/wallets/maya/edit')->put('/admin/wallets/maya', array_merge([
            'number' => '0918 765 4321',
            'number_confirmation' => '0918 765 4321',
            'account_name' => 'Labnasan Resort',
        ], $overrides));
    }

    public function test_maya_is_off_until_the_owner_sets_it_up(): void
    {
        $this->bookingPage()->assertOk()->assertSee('Pay with GCash')->assertDontSee('Maya');
        $this->get('/')->assertOk()->assertDontSee('Maya');
        $this->assertStringNotContainsString('Maya', app(ChatbotService::class)->buildContext());

        $this->actingAs($this->owner)->get('/admin/wallets')->assertOk()
            ->assertSee('E-wallets')
            ->assertSeeInOrder(['Maya', 'Not set up', 'Set up Maya'])
            ->assertSee('0917 123 4567');
    }

    public function test_only_the_owner_can_open_the_wallet_settings(): void
    {
        $staff = User::factory()->staff()->create();

        foreach ([$staff, $this->guest] as $user) {
            $this->actingAs($user)->get('/admin/wallets')->assertForbidden();
            $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
                ->put('/admin/wallets/maya', ['number' => '0918 765 4321', 'number_confirmation' => '0918 765 4321', 'account_name' => 'X'])
                ->assertForbidden();
        }

        $this->assertSame(0, PaymentWallet::count());
    }

    public function test_changing_where_guests_send_money_asks_for_the_password_first(): void
    {
        $this->actingAs($this->owner)->get('/admin/wallets/maya/edit')->assertRedirect(route('password.confirm'));
        $this->actingAs($this->owner)->put('/admin/wallets/maya', [
            'number' => '0918 765 4321', 'number_confirmation' => '0918 765 4321', 'account_name' => 'Labnasan Resort',
        ])->assertRedirect(route('password.confirm'));

        $this->assertSame(0, PaymentWallet::count());

        $this->asOwner()->get('/admin/wallets/maya/edit')->assertOk()->assertSee('Maya number');
    }

    public function test_once_the_owner_sets_up_maya_guests_can_pay_with_it(): void
    {
        $this->saveMaya(['number' => '0918-765-4321', 'number_confirmation' => '09187654321'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/wallets');

        $wallet = PaymentWallet::sole();
        $this->assertSame(PaymentMethod::Maya, $wallet->method);
        $this->assertSame('0918 765 4321', $wallet->number);
        $this->assertSame('Labnasan Resort', $wallet->account_name);
        $this->assertSame($this->owner->id, $wallet->updated_by);

        $this->bookingPage()->assertOk()
            ->assertSee('Pay with GCash or Maya')
            ->assertSee('Maya number')
            ->assertSee('0918 765 4321');

        $this->actingAs($this->owner)->get('/admin/wallets')->assertOk()
            ->assertSee('0918 765 4321')
            ->assertSee('Resort Owner')
            ->assertDontSee('Not set up');

        $this->actingAs($this->guest)
            ->from("/my/bookings/{$this->booking->reference_code}")
            ->post("/my/bookings/{$this->booking->reference_code}/transfer", [
                'method' => 'maya',
                'kind' => 'down',
                'reference_no' => '5550001112223',
                'screenshot' => UploadedFile::fake()->image('receipt.png', 400, 800),
            ])->assertSessionHasNoErrors();

        $this->assertSame(PaymentMethod::Maya, PaymentProof::sole()->method);
    }

    public function test_the_number_must_be_a_philippine_mobile_number_typed_twice(): void
    {
        $this->saveMaya(['number' => '12345', 'number_confirmation' => '12345'])->assertSessionHasErrors('number');
        $this->saveMaya(['number_confirmation' => '0918 765 4320'])->assertSessionHasErrors('number');
        $this->saveMaya(['account_name' => ''])->assertSessionHasErrors('account_name');
        $this->assertSame(0, PaymentWallet::count());

        $this->saveMaya(['number' => '+63 918 765 4321', 'number_confirmation' => '0918 765 4321'])->assertSessionHasNoErrors();
        $this->assertSame('0918 765 4321', PaymentWallet::sole()->number);
    }

    public function test_the_account_name_is_plain_text(): void
    {
        $this->saveMaya(['account_name' => '  <b>Labnasan</b>   Resort ']);

        $this->assertSame('Labnasan Resort', PaymentWallet::sole()->account_name);
    }

    public function test_the_maya_qr_is_shown_to_guests_and_replaced_without_leftovers(): void
    {
        $this->saveMaya(['qr' => UploadedFile::fake()->image('maya-qr.png', 400, 400)])->assertSessionHasNoErrors();
        $first = PaymentWallet::sole()->qr_path;
        Storage::disk('public')->assertExists($first);
        $this->bookingPage()->assertSee('Maya QR code for Labnasan Resort')->assertSee(Storage::disk('public')->url($first));

        $this->saveMaya(['qr' => UploadedFile::fake()->image('new-qr.jpg', 400, 400)])->assertSessionHasNoErrors();
        $second = PaymentWallet::sole()->qr_path;
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->saveMaya(['remove_qr' => '1'])->assertSessionHasNoErrors();
        $this->assertNull(PaymentWallet::sole()->qr_path);
        Storage::disk('public')->assertMissing($second);
        $this->bookingPage()->assertSee('0918 765 4321')->assertDontSee('Maya QR code');
    }

    public function test_the_qr_must_be_a_picture(): void
    {
        $this->saveMaya(['qr' => UploadedFile::fake()->create('qr.pdf', 50, 'application/pdf')])->assertSessionHasErrors('qr');
        $this->assertSame(0, PaymentWallet::count());
    }

    public function test_turning_maya_off_hides_it_again_even_if_the_server_has_a_number(): void
    {
        config(['bookease.payments.wallets.maya' => ['name' => 'Old Name', 'number' => '0999 000 0000']]);
        $this->saveMaya(['qr' => UploadedFile::fake()->image('maya-qr.png', 400, 400)]);
        $qr = PaymentWallet::sole()->qr_path;

        $this->asOwner()->delete('/admin/wallets/maya')->assertRedirect('/admin/wallets')->assertSessionHas('status');

        Storage::disk('public')->assertMissing($qr);
        $this->flushSession(); // the owner's "Maya is turned off" message isn't the guest's
        $this->bookingPage()->assertOk()->assertSee('Pay with GCash')->assertDontSee('Maya');
        $this->assertStringNotContainsString('Maya', app(ChatbotService::class)->buildContext());
        $this->actingAs($this->owner)->get('/admin/wallets')->assertSeeInOrder(['Maya', 'Not set up']);
    }

    public function test_the_chatbot_names_maya_as_soon_as_it_is_set_up(): void
    {
        // Cached between questions: saving the wallet must refresh it.
        $this->assertStringNotContainsString('Maya', app(ChatbotService::class)->buildContext());

        $this->saveMaya();

        $context = app(ChatbotService::class)->buildContext();
        $this->assertStringContainsString("send GCash or Maya to the resort's own wallet", $context);
        $this->assertStringContainsString('apart from sending GCash or Maya', $context);
    }

    public function test_the_report_lists_maya_only_once_it_is_set_up(): void
    {
        $this->actingAs($this->owner)->get('/admin/reports')->assertOk()
            ->assertDontSee('Maya')
            ->assertSee('GCash amounts count only after staff verify the transfer.');

        $this->saveMaya();

        $this->actingAs($this->owner)->get('/admin/reports')->assertOk()
            ->assertSee('GCash and Maya amounts count only after staff verify the transfer.');
    }

    public function test_staff_refunds_offer_maya_only_once_it_is_set_up(): void
    {
        $staff = User::factory()->staff()->create();
        $page = fn () => $this->actingAs($staff)->get(route('staff.bookings.show', $this->booking));

        $page()->assertOk()->assertSeeInOrder(['name="refund_method"', 'value="cash"', 'value="gcash"'], false)
            ->assertDontSee('value="maya"', false);

        $this->saveMaya();

        $page()->assertSeeInOrder(['name="refund_method"', 'value="cash"', 'value="gcash"', 'value="maya"'], false);
    }
}
