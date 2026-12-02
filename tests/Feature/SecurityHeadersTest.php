<?php

namespace Tests\Feature;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_pages_are_sent_with_framing_content_type_and_referrer_protection(): void
    {
        $response = $this->get(route('login.form'));

        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_redirects_for_unauthenticated_staff_also_carry_the_protection_headers(): void
    {
        $response = $this->get(route('staff.dashboard'));

        $response->assertRedirect(route('login.form'));
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
