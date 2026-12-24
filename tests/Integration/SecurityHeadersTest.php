<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Testing\HttpTestCase;

final class SecurityHeadersTest extends HttpTestCase
{
    public function testHtmlHasCsp(): void
    {
        $response = $this->get('/_health');
        $response->assertStatus(200);
        $csp = null;
        foreach ($response->response()->headers() as $name => $value) {
            if (strcasecmp($name, 'Content-Security-Policy') === 0) {
                $csp = $value;
                break;
            }
        }
        $this->assertTrue($csp !== null, 'CSP header missing');
        $this->assertStringContains("script-src 'self'", (string) $csp);
    }

    public function testApiIsNoStore(): void
    {
        $response = $this->get('/api/nope');
        $response->assertHeader('Cache-Control', 'no-store');
    }

    public function testNoHstsByDefault(): void
    {
        $response = $this->get('/_health');
        foreach ($response->response()->headers() as $name => $value) {
            $this->assertTrue(
                strcasecmp($name, 'Strict-Transport-Security') !== 0,
                'HSTS must be off by default'
            );
        }
        $this->assertTrue(true);
    }
}
