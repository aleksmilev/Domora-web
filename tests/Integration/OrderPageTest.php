<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Testing\HttpTestCase;

final class OrderPageTest extends HttpTestCase
{
    public function testRenders(): void
    {
        $response = $this->get('/order');
        $response->assertStatus(200);
        $body = $response->body();
        $this->assertStringContains('order-stepper', $body);
        $this->assertStringContains('id="order-content"', $body);
        $this->assertStringContains('За да изпратите поръчка, включете JavaScript.', $body);
        $this->assertStringContains('noindex', $body);
        $this->assertStringContains('Завършване на поръчката', $body);
    }
}
