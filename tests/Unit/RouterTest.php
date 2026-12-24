<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\MethodNotAllowedException;
use App\Core\NotFoundException;
use App\Core\Request;
use App\Core\Router;
use App\Testing\TestCase;

final class RouterTest extends TestCase
{
    public function testStaticRoute(): void
    {
        $router = new Router();
        $handler = [self::class, 'dummy'];
        $router->get('/categories', $handler);
        $match = $router->match(new Request('GET', '/categories'));
        $this->assertSame($handler, $match['handler']);
        $this->assertSame([], $match['params']);
    }

    public function testParam(): void
    {
        $router = new Router();
        $router->get('/product/{slug}', [self::class, 'dummy']);
        $match = $router->match(new Request('GET', '/product/pocket'));
        $this->assertSame(['slug' => 'pocket'], $match['params']);
    }

    public function testRegexParam(): void
    {
        $router = new Router();
        $router->post('/api/admin/products/{id:\d+}/archive', [self::class, 'dummy']);
        $match = $router->match(new Request('POST', '/api/admin/products/12/archive'));
        $this->assertSame(['id' => '12'], $match['params']);

        $this->assertThrows(NotFoundException::class, function () use ($router): void {
            $router->match(new Request('POST', '/api/admin/products/x/archive'));
        });
    }

    public function testMethodNotAllowed(): void
    {
        $router = new Router();
        $router->get('/x', [self::class, 'dummy']);
        $e = $this->assertThrows(MethodNotAllowedException::class, function () use ($router): void {
            $router->match(new Request('POST', '/x'));
        });
        $this->assertSame(['GET'], $e->allowed);
    }

    public function testHeadMatchesGet(): void
    {
        $router = new Router();
        $handler = [self::class, 'dummy'];
        $router->get('/categories', $handler);
        $match = $router->match(new Request('HEAD', '/categories'));
        $this->assertSame($handler, $match['handler']);
    }

    public function testTrailingSlashIsNotMatched(): void
    {
        $router = new Router();
        $router->get('/categories', [self::class, 'dummy']);
        $this->assertThrows(NotFoundException::class, function () use ($router): void {
            $router->match(new Request('GET', '/categories/'));
        });
    }

    public static function dummy(): void
    {
    }
}
