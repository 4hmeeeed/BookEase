<?php

namespace Tests\Feature\Auth;

use App\Models\Cottage;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Tests\TestCase;

/**
 * TC-01: a guest who signs up with an email address proves it before booking.
 * Google sign-ups, staff the owner creates, and the owner are already proven.
 */
class GuestEmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $email = 'ana@example.com'): void
    {
        $this->post('/register', [
            'name' => 'Ana Reyes',
            'email' => $email,
            'password' => 'password',
            'password_confirmation' => 'password',
            'privacy_consent' => '1',
        ]);
    }

    public function test_users_must_verify_their_email(): void
    {
        $this->assertInstanceOf(MustVerifyEmail::class, new User);
    }

    public function test_email_sign_up_gets_a_link_and_cannot_reserve_until_verified(): void
    {
        Notification::fake();
        $cottage = Cottage::factory()->create();

        $this->register();

        $user = User::where('email', 'ana@example.com')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);

        $this->get("/cottages/{$cottage->id}/book")->assertRedirect('/verify-email');
        $this->get('/my/bookings')->assertRedirect('/verify-email');
        $this->get('/verify-email')->assertOk()->assertSee('ana@example.com');

        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($link)->assertRedirect();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->get('/my/bookings')->assertOk();
    }

    public function test_a_mail_outage_does_not_break_sign_up(): void
    {
        $this->app->bind(\Illuminate\Contracts\Notifications\Dispatcher::class, fn () => new class implements \Illuminate\Contracts\Notifications\Dispatcher
        {
            public function send($notifiables, $notification): void
            {
                throw new RuntimeException('Brevo is down');
            }

            public function sendNow($notifiables, $notification, ?array $channels = null): void
            {
                throw new RuntimeException('Brevo is down');
            }
        });

        $this->register();

        $user = User::where('email', 'ana@example.com')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->hasVerifiedEmail());
    }

    public function test_google_sign_up_staff_and_owner_are_already_verified(): void
    {
        foreach ([User::factory()->create(), User::factory()->staff()->create(), User::factory()->admin()->create()] as $user) {
            $this->assertTrue($user->hasVerifiedEmail());
        }

        $this->actingAs(User::factory()->create(['google_id' => 'g-1']))
            ->get('/my/bookings')->assertOk();
    }

    public function test_accounts_made_before_verification_was_switched_on_are_marked_verified_once(): void
    {
        $old = User::factory()->unverified()->create(['created_at' => '2026-11-20 10:00:00']);
        $proven = User::factory()->create(['email_verified_at' => '2026-11-21 08:00:00']);

        $migration = require database_path('migrations/2026_12_03_000001_mark_existing_users_verified.php');
        $migration->up();

        $this->assertSame('2026-11-20 10:00:00', $old->fresh()->email_verified_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-21 08:00:00', $proven->fresh()->email_verified_at->format('Y-m-d H:i:s'));
        $this->assertSame(0, DB::table('users')->whereNull('email_verified_at')->count());
    }
}
