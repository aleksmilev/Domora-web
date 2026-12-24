<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Testing\HttpTestCase;

final class ManagePageTest extends HttpTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');
    }

    public function testRendersShell(): void
    {
        $this->actingAsAdmin();
        $response = $this->get('/admin/manage');
        $response->assertStatus(200);
        $body = $response->body();
        $this->assertStringContains('id="cms-root"', $body);
        $this->assertStringContains('manage.js', $body);
        $this->assertStringContains('product-editor.js', $body);
        $this->assertStringContains('data-template="manage"', $body);
        $this->assertStringContains('Админ · Управление на сайта', $body);
        $response->assertHeader('Cache-Control', 'no-store');
    }

    public function testGuestRedirect(): void
    {
        $this->get('/admin/manage')
            ->assertRedirect('/admin/portal?next=%2Fadmin%2Fmanage');
    }
}
