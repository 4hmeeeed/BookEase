<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every web page tells browsers not to frame it (clickjacking), not to sniff
 * content types, to keep referrers short and to stay on HTTPS.
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public static function pages(): array
    {
        return [['/'], ['/cottages'], ['/login']];
    }

    /** @dataProvider pages */
    public function test_pages_send_the_security_headers(string $url): void
    {
        $this->get($url)->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get('https://localhost/cottages')->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }
}
