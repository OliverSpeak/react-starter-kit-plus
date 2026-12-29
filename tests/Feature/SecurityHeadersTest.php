<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_only_run_scripts_carrying_the_request_nonce()
    {
        $response = $this->get(route('login'));

        $response->assertOk();

        $policy = (string) $response->headers->get('Content-Security-Policy');
        $nonce = Str::match("/script-src 'self' 'nonce-([A-Za-z0-9]+)'/", $policy);
        $this->assertNotSame('', $nonce);
        $response->assertSeeHtml('<script nonce="'.$nonce.'">');
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("base-uri 'self'", $policy);
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
    }

    public function test_each_request_gets_a_fresh_nonce()
    {
        $first = $this->get(route('login'))->headers->get('Content-Security-Policy');
        $second = $this->get(route('login'))->headers->get('Content-Security-Policy');

        $this->assertNotSame($first, $second);
    }

    public function test_referrers_and_sniffing_are_restricted()
    {
        $response = $this->get(route('login'));

        $response->assertHeader('Referrer-Policy', 'same-origin');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $this->assertStringContainsString('camera=()', (string) $response->headers->get('Permissions-Policy'));
    }

    public function test_https_requests_outside_local_stay_on_https()
    {
        $response = $this->get('https://localhost/login');

        $response->assertHeader('Strict-Transport-Security', 'max-age=63072000; includeSubDomains');
        $this->assertStringContainsString('upgrade-insecure-requests', (string) $response->headers->get('Content-Security-Policy'));
    }

    public function test_plain_http_requests_are_not_sent_to_https()
    {
        $response = $this->get('http://localhost/login');

        $response->assertHeaderMissing('Strict-Transport-Security');
        $this->assertStringNotContainsString('upgrade-insecure-requests', (string) $response->headers->get('Content-Security-Policy'));
    }

    public function test_a_policy_set_by_the_response_is_kept()
    {
        Route::middleware('web')->get('/_security-headers-test/own-policy', fn () => response('ok')
            ->header('Content-Security-Policy', "default-src 'none'"));

        $this->get('/_security-headers-test/own-policy')
            ->assertHeader('Content-Security-Policy', "default-src 'none'");
    }

    public function test_debug_error_pages_keep_only_the_framing_policy()
    {
        config(['app.debug' => true]);
        Route::middleware('web')->get('/_security-headers-test/fails', fn () => throw new RuntimeException('Boom'));

        $this->get('/_security-headers-test/fails')
            ->assertInternalServerError()
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
    }

    public function test_error_pages_keep_the_full_policy_without_debug()
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_security-headers-test/fails', fn () => throw new RuntimeException('Boom'));

        $policy = (string) $this->get('/_security-headers-test/fails')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("object-src 'none'", $policy);
    }

    public function test_the_health_page_has_the_policy_too()
    {
        $response = $this->get('/up');

        $response->assertOk();
        $this->assertStringContainsString("script-src 'self' 'nonce-", (string) $response->headers->get('Content-Security-Policy'));
    }
}
