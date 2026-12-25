<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\Config;
use App\Models\CatalogRepository;
use App\Services\Content;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class ProductApiTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');

        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/product-api-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }

        $this->seed();
        $this->clock('2026-12-24T12:00:00+00:00');
    }

    public function tearDown(): void
    {
        if ($this->uploadsDir !== '' && is_dir($this->uploadsDir)) {
            $this->removeTree($this->uploadsDir);
        }
        parent::tearDown();
    }

    public function testCreateMinimal(): void
    {
        $this->actingAsAdmin();
        $categoryId = $this->categoryId('mattresses');

        $response = $this->postJson('/api/admin/products', [
            'name' => 'Тестов продукт',
            'code' => 'DM-TEST-001',
            'info' => 'Кратко описание',
            'description' => 'Пълно описание на продукта',
            'deliveryText' => '2–5 работни дни',
            'primaryCategoryId' => $categoryId,
            'categoryIds' => [$categoryId],
            'base' => [
                'regularCents' => 19900,
                'discount' => false,
                'kind' => 'percent',
                'value' => 0,
                'display' => 'percent',
                'start' => null,
                'end' => null,
            ],
            'variants' => [],
            'specs' => [],
            'gallery' => [],
            'mainImage' => null,
        ]);
        $response->assertStatus(200);
        $data = $response->json()['data'] ?? [];
        $this->assertTrue(isset($data['id'], $data['slug'], $data['updatedAt'], $data['url']));
        $this->assertSame('testov-produkt', $data['slug'] ?? null);

        $listing = $this->get($this->categoryPath('mattresses'))->assertStatus(200)->body();
        $this->assertStringContains('Тестов продукт', $listing);
    }

    public function testCodeCaseInsensitive(): void
    {
        $this->actingAsAdmin();
        $payload = $this->minimalPayload();
        $payload['code'] = 'dm-mat-024';

        $response = $this->postJson('/api/admin/products', $payload);
        $response->assertStatus(422);
        $json = $response->json();
        $this->assertSame('code', $json['field'] ?? null);
        $this->assertSame('Този продуктов код вече се използва.', $json['error'] ?? null);
    }

    public function testDiscountOver100(): void
    {
        $this->actingAsAdmin();
        $json = $this->loadPocket();
        $json['base']['discount'] = true;
        $json['base']['kind'] = 'percent';
        $json['base']['value'] = 10000; // exactly 100% would make the item free

        $response = $this->postJson('/api/admin/products/' . $json['id'], $json);
        $response->assertStatus(422);
        $this->assertSame(
            'Намалението трябва да е по-малко от 100%.',
            $response->json()['error'] ?? null
        );
    }

    public function testAmountOverRegular(): void
    {
        $this->actingAsAdmin();
        $json = $this->loadPocket();
        $json['base']['discount'] = true;
        $json['base']['kind'] = 'amount';
        $json['base']['regularCents'] = 10000;
        $json['base']['value'] = 10000; // equal to the price would make the item free

        $response = $this->postJson('/api/admin/products/' . $json['id'], $json);
        $response->assertStatus(422);
        $this->assertSame(
            'Намалението трябва да е по-малко от редовната цена.',
            $response->json()['error'] ?? null
        );
    }

    public function testDatesOrder(): void
    {
        $this->actingAsAdmin();
        $json = $this->loadPocket();
        $json['base']['discount'] = true;
        $json['base']['kind'] = 'percent';
        $json['base']['value'] = 1000;
        $json['base']['start'] = '2027-02-01';
        $json['base']['end'] = '2027-01-01';

        $response = $this->postJson('/api/admin/products/' . $json['id'], $json);
        $response->assertStatus(422);
        $this->assertSame(
            'Крайната дата трябва да е след или равна на началната.',
            $response->json()['error'] ?? null
        );
    }

    public function testDuplicateSizes(): void
    {
        $this->actingAsAdmin();
        $json = $this->loadPocket();
        $rule = $json['variants'][0]['rule'];
        $json['variants'] = [
            ['size' => '160/200', 'madeToOrder' => false, 'rule' => $rule],
            ['size' => '160 x 200', 'madeToOrder' => false, 'rule' => $rule],
        ];

        $response = $this->postJson('/api/admin/products/' . $json['id'], $json);
        $response->assertStatus(422);
        $this->assertSame('Размерите трябва да са уникални.', $response->json()['error'] ?? null);
    }

    public function testDuplicateSpecLabels(): void
    {
        $this->actingAsAdmin();
        $json = $this->loadPocket();
        $json['specs'] = [
            ['label' => 'Вид', 'value' => 'А'],
            ['label' => 'Вид', 'value' => 'Б'],
        ];

        $response = $this->postJson('/api/admin/products/' . $json['id'], $json);
        $response->assertStatus(422);
        $this->assertSame(
            'Характеристиките трябва да имат уникални имена.',
            $response->json()['error'] ?? null
        );
    }

    public function testStaleUpdatedAtIs409(): void
    {
        $this->actingAsAdmin();
        $json = $this->loadPocket();
        $json['updatedAt'] = '2000-01-01 00:00:00';

        $response = $this->postJson('/api/admin/products/' . $json['id'], $json);
        $response->assertStatus(409);
        $this->assertSame('conflict', $response->json()['code'] ?? null);
        $this->assertSame(
            'Записът е променен от друг потребител. Презаредете и опитайте отново.',
            $response->json()['error'] ?? null
        );
    }

    public function testRemoveAllVariants(): void
    {
        $this->actingAsAdmin();
        $json = $this->loadPocket();
        $json['variants'] = [];
        $json['defaultSize'] = null;

        $this->postJson('/api/admin/products/' . $json['id'], $json)->assertStatus(200);

        $baseCents = (int) $json['base']['regularCents'];
        if (!empty($json['base']['discount']) && ($json['base']['kind'] ?? '') === 'percent') {
            $baseCents = (int) round($baseCents * (1 - ((int) $json['base']['value'] / 10000)));
        }
        $formatted = $this->formatCentsBg($baseCents);

        $product = $this->get($this->productPath('pocket'))->assertStatus(200)->body();
        $this->assertStringContains($formatted, $product);

        $quote = $this->postJson('/api/cart/quote', [
            'items' => [['slug' => 'pocket', 'size' => '160/200', 'quantity' => 1]],
        ]);
        $quote->assertStatus(200);
        $unavailable = $quote->json()['data']['unavailable'] ?? [];
        $this->assertTrue(is_array($unavailable) && $unavailable !== []);
        $this->assertSame('pocket', $unavailable[0]['slug'] ?? null);
    }

    public function testArchiveRestore(): void
    {
        $this->actingAsAdmin();
        $id = $this->pocketId();

        $this->postJson('/api/admin/products/' . $id . '/archive', [])->assertStatus(200);
        $this->get($this->productPath('pocket'))->assertStatus(404);

        $list = $this->get('/api/admin/products?status=archived')->assertStatus(200)->json()['data'];
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $list['items'] ?? []);
        $this->assertTrue(in_array($id, $ids, true));

        $this->postJson('/api/admin/products/' . $id . '/restore', [])->assertStatus(200);
        $this->get($this->productPath('pocket'))->assertStatus(200);
    }

    public function testListIsPaginated(): void
    {
        $this->actingAsAdmin();
        \App\Core\Config::instance()->set('admin.products_page_size', 5);

        $first = $this->get('/api/admin/products?status=all')->assertStatus(200)->json()['data'];
        $this->assertSame(1, $first['page']);
        $this->assertSame(5, $first['pageSize']);
        $this->assertSame(5, count($first['items']));
        $this->assertTrue($first['count'] > 5);

        $second = $this->get('/api/admin/products?status=all&page=2')->assertStatus(200)->json()['data'];
        $this->assertSame(2, $second['page']);
        $this->assertSame($first['count'], $second['count']);
        $this->assertTrue($first['items'][0]['id'] !== $second['items'][0]['id']);

        $beyond = $this->get('/api/admin/products?status=all&page=999')->assertStatus(200)->json()['data'];
        $this->assertSame((int) ceil($first['count'] / 5), $beyond['page']);
    }

    public function testGuest401(): void
    {
        $response = $this->get('/api/admin/products');
        $response->assertStatus(401);
        $this->assertSame('auth', $response->json()['code'] ?? null);
    }

    public function testCsrf403(): void
    {
        $this->actingAsAdmin();
        $response = $this->withoutCsrf()->postJson('/api/admin/products', $this->minimalPayload());
        $response->assertStatus(403);
        $this->assertSame('csrf', $response->json()['code'] ?? null);
    }

    /** @return array<string, mixed> */
    private function loadPocket(): array
    {
        $id = $this->pocketId();
        $response = $this->get('/api/admin/products/' . $id);
        $response->assertStatus(200);
        $data = $response->json()['data'] ?? null;
        $this->assertTrue(is_array($data));
        return $data;
    }

    /** @return array<string, mixed> */
    private function minimalPayload(): array
    {
        return [
            'name' => 'Друг продукт',
            'code' => 'DM-OTHER-001',
            'info' => 'Кратко',
            'description' => 'Описание',
            'deliveryText' => '2–5 работни дни',
            'categoryIds' => [],
            'primaryCategoryId' => null,
            'base' => [
                'regularCents' => 1000,
                'discount' => false,
                'kind' => 'percent',
                'value' => 0,
                'display' => 'percent',
                'start' => null,
                'end' => null,
            ],
            'variants' => [],
            'specs' => [],
            'gallery' => [],
            'mainImage' => null,
        ];
    }

    private function pocketId(): int
    {
        $id = $this->db()->scalar('SELECT id FROM products WHERE slug = :s', ['s' => 'pocket']);
        $this->assertTrue(is_int($id) || (is_string($id) && ctype_digit($id)));
        return (int) $id;
    }

    private function categoryId(string $slug): int
    {
        $id = $this->db()->scalar('SELECT id FROM categories WHERE slug = :s', ['s' => $slug]);
        $this->assertTrue(is_int($id) || (is_string($id) && ctype_digit($id)));
        return (int) $id;
    }

    private function seed(): void
    {
        $db = $this->db();
        $clock = new Clock();
        $images = new SeedImages(
            $db,
            $clock,
            $this->uploadsDir,
            APP_ROOT . '/demo/assets/images'
        );
        (new DemoSeeder(
            $db,
            $clock,
            $images,
            $this->uploadsDir,
            APP_ROOT . '/database/seed/demo-catalog.json',
            APP_ROOT . '/database/seed/demo-extras.php'
        ))->run(true);
        (new CatalogRepository($db))->reindexSearchText();

        /** @var array{keys: array<string, mixed>, images: array<string, mixed>, groups: array<string, mixed>} $registry */
        $registry = require APP_ROOT . '/app/Content/registry.php';
        $content = new Content(new \App\Models\ContentRepository($db), $registry);
        \App\Core\Kernel::instance()->container()->set(
            Content::class,
            static fn (): Content => $content
        );
    }

    private function formatCentsBg(int $cents): string
    {
        $euros = intdiv($cents, 100);
        $frac = $cents % 100;
        return $euros . ',' . str_pad((string) $frac, 2, '0', STR_PAD_LEFT);
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
