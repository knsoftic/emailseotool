<?php

namespace Tests\Feature;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_every_page_sends_the_browser_security_headers(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        // Redirects and error pages too.
        $this->get('/')->assertRedirect()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->get('/no-such-page')->assertNotFound()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_plain_http_goes_to_the_https_address_in_production(): void
    {
        config(['app.url' => 'https://hunario.com', 'app.force_https' => true]);

        $this->get('http://hunario.com/login?x=1')->assertStatus(301)->assertRedirect('https://hunario.com/login?x=1');
        // A form sent over HTTP keeps its method (308), and the Host header is never trusted.
        $this->post('http://evil.example/login', [], ['Host' => 'evil.example'])
            ->assertStatus(308)->assertRedirect('https://hunario.com/login');

        // Already HTTPS, or TLS on port 443 without the HTTPS flag: no redirect, no loop.
        $this->get('https://hunario.com/login')->assertOk();
        $this->call('GET', 'http://hunario.com:443/login')->assertOk();
        // Certificate renewal checks stay on HTTP.
        $this->get('http://hunario.com/.well-known/acme-challenge/abc')->assertNotFound();
    }

    public function test_no_redirect_when_turned_off_or_app_url_is_not_https(): void
    {
        config(['app.url' => 'https://hunario.com', 'app.force_https' => false]);
        $this->get('http://hunario.com/login')->assertOk();

        config(['app.url' => 'http://localhost', 'app.force_https' => true]);
        $this->get('http://localhost/login')->assertOk();
    }
}
