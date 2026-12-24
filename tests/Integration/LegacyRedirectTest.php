<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Testing\HttpTestCase;

final class LegacyRedirectTest extends HttpTestCase
{
    public function testIndexHtml(): void
    {
        $this->get('/index.html')->assertStatus(301)->assertHeader('Location', '/');
    }

    public function testMobileHtml(): void
    {
        $this->get('/mobile.html')->assertStatus(301)->assertHeader('Location', '/');
    }

    public function testCategoriesHtml(): void
    {
        $this->get('/categories.html')->assertStatus(301)->assertHeader('Location', '/categories');
    }

    public function testCategoryHtmlDefault(): void
    {
        $this->get('/category.html')->assertStatus(301)->assertHeader('Location', '/category/mattresses');
    }

    public function testCategoryHtmlOffersWithGroup(): void
    {
        $this->get('/category.html?category=offers&group=mattresses')
            ->assertStatus(301)
            ->assertHeader('Location', '/promotions?group=mattresses');
    }

    public function testCategoryHtmlOffersPlain(): void
    {
        $this->get('/category.html?category=offers')
            ->assertStatus(301)
            ->assertHeader('Location', '/promotions');
    }

    public function testCategoryHtmlWithFilters(): void
    {
        $this->get('/category.html?category=mattresses&type=ty0,ty1&sort=1')
            ->assertStatus(301)
            ->assertHeader('Location', '/category/mattresses?type=ty0,ty1&sort=1');
    }

    public function testCategoryHtmlSearch(): void
    {
        $this->get('/category.html?q=диван&type=ty0')
            ->assertStatus(301)
            ->assertHeader('Location', '/search?q=' . rawurlencode('диван') . '&type=ty0');
    }

    public function testProductHtmlDefault(): void
    {
        $this->get('/product.html')->assertStatus(301)->assertHeader('Location', '/product/pocket');
    }

    public function testProductHtmlWithSize(): void
    {
        $this->get('/product.html?product=pocket&size=160/200')
            ->assertStatus(301)
            ->assertHeader('Location', '/product/pocket?size=160/200');
    }

    public function testInfoPages(): void
    {
        foreach (['about', 'stores', 'delivery', 'payments', 'installments', 'returns', 'terms', 'privacy'] as $page) {
            $this->get('/' . $page . '.html')
                ->assertStatus(301)
                ->assertHeader('Location', '/' . $page);
        }
    }

    public function test404Html(): void
    {
        $this->get('/404.html')->assertStatus(404);
    }

    public function testOrderHtml(): void
    {
        $this->get('/order.html')->assertStatus(301)->assertHeader('Location', '/order');
    }
}
